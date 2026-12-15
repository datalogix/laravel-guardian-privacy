<x-guardian::card
    page="accept-terms"
    :title="__('Accept the terms')"
    :description="__('Please read and accept our terms to continue.')"
>
    <x-guardian::form wire:submit="submit" class="space-y-6">
        @foreach ($documents as $document)
            <section class="space-y-2">
                <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $document['label'] }}</h2>

                @if (filled($document['html'] ?? null))
                    <div
                        class="prose prose-sm dark:prose-invert max-h-64 max-w-none overflow-y-auto rounded-lg border border-zinc-200 p-4 dark:border-zinc-700"
                        tabindex="0"
                        role="region"
                        aria-label="{{ $document['label'] }}"
                    >
                        {!! $document['html'] !!}
                    </div>
                @elseif (filled($document['pdf'] ?? null))
                    <iframe
                        src="{{ $document['pdf'] }}"
                        title="{{ $document['label'] }}"
                        class="h-96 w-full rounded-lg border border-zinc-200 dark:border-zinc-700"
                    ></iframe>
                    <x-guardian::link :href="$document['pdf']" target="_blank" rel="noopener" class="text-sm">
                        {{ __('Open the :document', ['document' => $document['label']]) }}
                    </x-guardian::link>
                @elseif (filled($document['url'] ?? null))
                    <x-guardian::link :href="$document['url']" target="_blank" rel="noopener" class="text-sm">
                        {{ __('Read the :document', ['document' => $document['label']]) }}
                    </x-guardian::link>
                @endif

                <x-guardian::checkbox :name="'accepted.'.$document['key']">
                    {{ __('I have read and accept the :document', ['document' => $document['label']]) }}
                </x-guardian::checkbox>
            </section>
        @endforeach

        <x-guardian::button type="submit" full>{{ __('Accept and continue') }}</x-guardian::button>
    </x-guardian::form>

    @if ($logoutUrl = guardian()->getLogoutUrl())
        <x-slot:footer>
            <x-guardian::link :href="$logoutUrl">{{ __('Log out') }}</x-guardian::link>
        </x-slot:footer>
    @endif
</x-guardian::card>
