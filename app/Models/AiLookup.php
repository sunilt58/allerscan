<?php

namespace App\Models;

use Database\Factories\AiLookupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An AI research request for a barcode that is not in the catalog yet.
 */
class AiLookup extends Model
{
    /** @use HasFactory<AiLookupFactory> */
    use HasFactory;

    protected $fillable = ['barcode', 'status', 'label_status', 'allergens_from_label', 'user_id', 'product_id', 'error'];

    protected function casts(): array
    {
        return ['allergens_from_label' => 'boolean'];
    }

    public function isSearching(): bool
    {
        return in_array($this->status, ['pending', 'searching'], true);
    }

    /**
     * Whether the web research or a label photo is still being worked on.
     */
    public function isWorking(): bool
    {
        return $this->isSearching() || $this->label_status === 'reading';
    }

    /**
     * Whether this person (null for a guest) can send a label photo now, including while the web research
     * runs. Products the team has checked or archived are left alone, and a guest can't replace a label
     * that has already been read: a photo of another product would remove real allergens.
     */
    public function acceptsLabel(?User $user): bool
    {
        return $this->label_status !== 'reading'
            && ($user || ($this->label_status !== 'found' && ! $this->allergens_from_label))
            && (! $this->product || ($this->product->is_active && $this->product->isAiDraft()));
    }

    /**
     * Whether to ask this person (null for a guest) for a label photo: none has been read yet.
     */
    public function needsLabel(?User $user): bool
    {
        return $this->acceptsLabel($user) && $this->label_status !== 'found';
    }

    /**
     * Whether there is nothing left to ask the shopper: the label has been read, or the team has checked
     * the product.
     */
    public function isComplete(): bool
    {
        return ! $this->isWorking() && $this->product?->is_active
            && ($this->label_status === 'found' || ! $this->product->isAiDraft());
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
