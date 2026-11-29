<?php

namespace App\Services;

use App\Jobs\ResearchUnregisteredProduct;
use App\Models\AiLookup;
use App\Models\Allergen;
use App\Models\Product;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Starts AI research for barcodes that are not in the catalog, within the daily limits, and saves what it
 * finds as "ai_draft" products. A product the team has already recorded is never overwritten.
 */
class UnregisteredProductLookup
{
    private const ICONS = ['Food' => '📦', 'Drinks' => '🧃', 'Snacks' => '🍪', 'Daily' => '🧴'];

    public function __construct(private Gemini $gemini) {}

    public function isAvailable(): bool
    {
        return (bool) config('allerscan.ai.enabled') && $this->gemini->isConfigured();
    }

    /**
     * The barcode's lookup, started now if there is none yet and the limits allow it. Null means AI
     * research is off or today's limit for this person or for everyone has been reached.
     */
    public function lookupFor(string $barcode, Request $request): ?AiLookup
    {
        if (! $this->isAvailable() || ! static::isRetailBarcode($barcode)) {
            return null;
        }
        $existing = AiLookup::where('barcode', $barcode)->first();
        if ($existing) {
            return $existing;
        }
        if (! $this->takeDailyAllowance($request)) {
            return null;
        }
        try {
            $lookup = AiLookup::create(['barcode' => $barcode, 'user_id' => $request->user()?->id]);
        } catch (UniqueConstraintViolationException) {
            // Two scans of the same new barcode at once: the other request started the research.
            return AiLookup::where('barcode', $barcode)->first();
        }
        ResearchUnregisteredProduct::dispatch($lookup);

        return $lookup;
    }

    /**
     * A JAN/EAN-13, EAN-8 or UPC-A code with a valid check digit: only these name a product to look up.
     */
    public static function isRetailBarcode(string $barcode): bool
    {
        if (! preg_match('/^(\d{8}|\d{12}|\d{13})$/', $barcode)) {
            return false;
        }
        $digits = array_map('intval', str_split(str_pad($barcode, 13, '0', STR_PAD_LEFT)));
        $sum = 0;
        foreach (array_slice($digits, 0, 12) as $index => $digit) {
            $sum += $digit * ($index % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10 === $digits[12];
    }

    /**
     * Counts one AI request against the person's and everyone's daily limit.
     */
    public function takeDailyAllowance(Request $request): bool
    {
        $person = 'ai-lookup:'.($request->user() ? 'user:'.$request->user()->id : 'ip:'.hash('sha256', (string) $request->ip()));
        if (RateLimiter::tooManyAttempts($person, (int) config('allerscan.ai.per_person_daily_limit'))
            || RateLimiter::tooManyAttempts('ai-lookup:everyone', (int) config('allerscan.ai.daily_limit'))) {
            return false;
        }
        RateLimiter::hit($person, 86400);
        RateLimiter::hit('ai-lookup:everyone', 86400);

        return true;
    }

    /**
     * Saves what the web research found. Allergens already read from a label photo are kept.
     *
     * @param  array{name_ja: string, name_en: string, size: string, category?: string, allergen_codes: list<string>, source: string, sources: list<array{title: string, url: string}>}  $result
     */
    public function saveWebResult(AiLookup $lookup, array $result): void
    {
        $this->updateDraft($lookup, ['status' => 'found'], function (Product $product, AiLookup $current) use ($result): ?array {
            $category = $result['category'] ?? 'Food';
            $product->fill([
                ...array_filter(Arr::only($result, ['name_ja', 'name_en', 'size']), filled(...)),
                'category' => $category,
                'icon' => self::ICONS[$category],
                'ai_sources' => $result['sources'],
            ]);
            if ($current->allergens_from_label) {
                return null;
            }
            $product->source = mb_substr($result['source'], 0, 255);

            return $result['allergen_codes'];
        });
    }

    /**
     * Saves what a label photo showed. Its allergens replace the web research's, but a photo without any,
     * which may have missed the allergen text, never removes allergens. Its name is used only until the
     * web research finds one.
     *
     * @param  array{name_ja: string, allergen_codes: list<string>, source: string}  $label
     */
    public function saveLabel(AiLookup $lookup, array $label): void
    {
        $hasAllergens = $label['allergen_codes'] !== [];
        $finished = ['label_status' => 'found'] + ($hasAllergens ? ['allergens_from_label' => true] : []);
        $this->updateDraft($lookup, $finished, function (Product $product, AiLookup $current) use ($label, $hasAllergens): ?array {
            if ($current->status !== 'found' && $label['name_ja'] !== '') {
                $product->fill(['name_ja' => $label['name_ja'], 'name_en' => $label['name_ja']]);
            }
            if ($hasAllergens || ! $product->exists) {
                $product->source = mb_substr($label['source'], 0, 255);
            }

            return $hasAllergens ? $label['allergen_codes'] : null;
        });
    }

    /**
     * Changes the barcode's "ai_draft" product, creating it if needed, and records the finished step with
     * it. The lookup is locked because the web research and the label photo can finish at the same time.
     *
     * @param  array<string, mixed>  $finished
     * @param  callable(Product, AiLookup): (list<string>|null)  $change  Returns the new allergen codes, or null to keep them.
     */
    private function updateDraft(AiLookup $lookup, array $finished, callable $change): void
    {
        DB::transaction(function () use ($lookup, $finished, $change): void {
            $current = AiLookup::lockForUpdate()->findOrFail($lookup->id);
            $product = Product::lockForUpdate()->where('barcode', $current->barcode)->first() ?? new Product([
                'barcode' => $current->barcode,
                'name_ja' => "商品（{$current->barcode}）",
                'name_en' => "Product {$current->barcode}",
                'size' => '',
                'category' => 'Food',
                'icon' => self::ICONS['Food'],
                'price' => 0,
                'tax_rate' => 8,
                'information_status' => 'ai_draft',
                'is_demo' => false,
                'is_active' => true,
            ]);
            if ($product->isAiDraft()) {
                $allergenCodes = $change($product, $current);
                $product->save();
                if ($allergenCodes !== null) {
                    $product->allergens()->sync(Allergen::whereIn('code', $allergenCodes)->pluck('id'));
                }
            }
            $current->update([...$finished, 'product_id' => $product->id]);
        });
        $lookup->refresh();
    }
}
