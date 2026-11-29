<div class="ai-statuses" @if($lookup->isWorking()) wire:poll.3s @endif role="status" aria-live="polite">
    <div class="ai-status">
        @if($lookup->isSearching())
            <span class="ai-spinner" aria-hidden="true"></span><div><strong>{{ __('AI is looking up this product…') }}</strong><p>{{ $lookup->needsLabel(auth()->user()) ? __('This usually takes less than a minute. Please take the label photo below while you wait.') : __('This usually takes less than a minute.') }}</p></div>
        @elseif($lookup->product?->is_active)
            <x-icon name="info"/><div><strong>{{ __('AI found this product.') }}</strong><p>{{ $lookup->product->name }}</p><p><a class="text-link" href="{{ route('catalog.show', $lookup->product) }}">{{ __('View the AI estimate') }} ↗</a></p></div>
        @elseif($lookup->status === 'failed')
            <x-icon name="info"/><div><strong>{{ __('AI research didn’t work this time.') }}</strong><p>{{ __('A photo of the ingredients label lets AI read its allergens.') }}</p></div>
        @else
            <x-icon name="info"/><div><strong>{{ __('AI couldn’t find this product on the web.') }}</strong><p>{{ __('A photo of the ingredients label lets AI read its allergens.') }}</p></div>
        @endif
    </div>
    @if($lookup->label_status)
        <div class="ai-status">
            @if($lookup->label_status === 'reading')
                <span class="ai-spinner" aria-hidden="true"></span><div><strong>{{ __('AI is reading the label photo…') }}</strong><p>{{ __('The product opens by itself when AI has finished.') }}</p></div>
            @elseif($lookup->label_status === 'found')
                <x-icon name="check"/><div><strong>{{ __('AI read the label photo.') }}</strong>@if($lookup->isSearching())<p>{{ __('The product opens by itself when AI has finished.') }}</p>@endif</div>
            @elseif($lookup->label_status === 'not_label')
                <x-icon name="info"/><div><strong>{{ __('The label couldn’t be read.') }}</strong><p>{{ __('Take the photo again so the ingredients and allergen text fill the frame and are in focus.') }}</p></div>
            @else
                <x-icon name="info"/><div><strong>{{ __('AI couldn’t read the photo this time.') }}</strong><p>{{ __('Please try again later, or check the package label yourself.') }}</p></div>
            @endif
        </div>
    @endif
</div>
