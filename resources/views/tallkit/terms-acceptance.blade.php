@php($linked = collect($documents)->map(fn (array $document) => ($href = $document['url'] ?? $document['pdf']) ? '<a class="underline" href="'.e($href).'" target="_blank" rel="noopener noreferrer">'.e($document['label']).'</a>' : e($document['label'])))
{{-- Ticking it sends the versions shown: once one changes, it is no longer ticked. --}}
<div
    class="space-y-2"
    wire:key="terms-{{ md5($versions) }}"
    x-data="{
        versions: @js($versions),
        get accepted() { return this.$wire.fields.terms === this.versions },
        set accepted(isAccepted) { this.$wire.set('fields.terms', isAccepted ? this.versions : null, false) },
    }"
>
    <tk:checkbox name="fields.terms" x-model="accepted" :wire:model="null" required>
        {!! __('I have read and accept the :documents', ['documents' => $linked->count() > 1 ? $linked->slice(0, -1)->join(', ').' '.__('and').' '.$linked->last() : $linked->first()]) !!}
    </tk:checkbox>

    @foreach (collect($documents)->whereNull('url')->whereNull('pdf') as $document)
        <details class="text-sm">
            <summary class="cursor-pointer underline">{{ $document['label'] }}</summary>
            <div class="prose prose-sm dark:prose-invert mt-2 max-h-48 max-w-none overflow-y-auto rounded border p-3">
                {!! $document['html'] !!}
            </div>
        </details>
    @endforeach
</div>
