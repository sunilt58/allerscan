<?php

namespace App\Http\Controllers;

use App\Jobs\ReadProductLabel;
use App\Models\AiLookup;
use App\Services\UnregisteredProductLookup;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AiLookupController extends Controller
{
    /**
     * The "AI is looking this up" page for a barcode that is not in the catalog. It asks for a label photo
     * while AI searches, and moves on to the product once the label has been read, unless the shopper
     * came back to send another photo.
     */
    public function show(Request $request, string $barcode): View|RedirectResponse
    {
        $lookup = AiLookup::with('product')->where('barcode', $barcode)->first();
        if (! $lookup) {
            return redirect()->route('scan');
        }
        $addingLabel = $request->boolean('label') && $lookup->acceptsLabel($request->user());
        if (! $addingLabel && $lookup->isComplete()) {
            return redirect()->route('catalog.show', ['product' => $lookup->product, 'new' => 1]);
        }

        return view('scan-pending', ['lookup' => $lookup, 'addingLabel' => $addingLabel]);
    }

    /**
     * A shopper's photo of the ingredients label, read by AI in the background. No account is needed for
     * the first one (see AiLookup::acceptsLabel), and each photo counts toward the daily limits.
     */
    public function storeLabel(Request $request, string $barcode, UnregisteredProductLookup $lookups): RedirectResponse
    {
        $lookup = AiLookup::with('product')->where('barcode', $barcode)->firstOrFail();
        $request->validate([
            // HEIC is what iPhones save; SVG is not accepted.
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:8192'],
        ]);
        $back = redirect()->route('scan.pending', ['barcode' => $barcode]);
        if (! $lookup->acceptsLabel($request->user())) {
            return $back;
        }
        if (! $lookups->isAvailable() || ! $lookups->takeDailyAllowance($request)) {
            return $back->withErrors(['photo' => __('AI research has reached today’s limit. Please try again tomorrow.')]);
        }
        $path = $request->file('photo')->store('label-photos', 'local');
        $lookup->update(['label_status' => 'reading', 'error' => null]);
        ReadProductLabel::dispatch($lookup, $path);

        return $back;
    }
}
