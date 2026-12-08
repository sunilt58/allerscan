<?php

namespace App\Livewire;

use App\Models\AiLookup;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Shows the progress of the web research and the label photo for an unregistered barcode, checking every
 * few seconds while either runs. It opens the product, at its allergens read aloud (?new=1), once the
 * label has been read; until then it stays,
 * so that a shopper taking the photo isn't interrupted.
 */
class AiLookupStatus extends Component
{
    #[Locked]
    public string $barcode = '';

    #[Locked]
    public bool $addingLabel = false;

    #[Locked]
    public bool $readingLabel = false;

    public function render(): View
    {
        $lookup = AiLookup::with('product')->where('barcode', $this->barcode)->firstOrFail();
        if (! $this->addingLabel && $lookup->isComplete()) {
            $this->redirectRoute('catalog.show', ['product' => $lookup->product, 'new' => 1]);
        } elseif ($this->readingLabel && in_array($lookup->label_status, ['not_label', 'failed'], true)) {
            // The photo form is outside this component; reload the page to show it again for another try.
            $this->redirectRoute('scan.pending', ['barcode' => $this->barcode]);
        }
        $this->readingLabel = $lookup->label_status === 'reading';

        return view('livewire.ai-lookup-status', ['lookup' => $lookup]);
    }
}
