{{-- On the registration form: one checkbox accepting every document of the privacy plugin. Ticking it sends the versions
shown: once one changes, it is no longer ticked. --}}
@if (count($documents) > 0)
    <div
        class="space-y-2"
        wire:key="terms-{{ md5($versions) }}"
        x-data="{
        versions: @js($versions),
        get accepted() { return this.$wire.fields.terms === this.versions },
        set accepted(isAccepted) { this.$wire.set('fields.terms', isAccepted ? this.versions : null, false) },
    }"
    >
        {{-- Not <x-guardian::checkbox>, which would send whether it is ticked. --}}
        <div class="space-y-1.5">
            <label for="fields.terms" class="flex items-start gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                <input
                    id="fields.terms"
                    name="fields.terms"
                    type="checkbox"
                    x-model="accepted"
                    required
                    @error('fields.terms') aria-invalid="true" aria-describedby="fields.terms-error" @enderror
                    class="mt-0.5 h-4 w-4 accent-zinc-900 dark:accent-zinc-100"
                />
                <span>{{ __('I have read and accept:') }}</span>
            </label>

            @error('fields.terms')
                <p id="fields.terms-error" role="alert" class="text-sm text-red-600 dark:text-red-400">
                    {{ $message }}
                </p>
            @enderror
        </div>

        <ul class="ml-6 list-disc space-y-1 text-sm">
            @foreach ($documents as $document)
                <li>
                    @if ($href = $document['url'] ?? $document['pdf'] ?? null)
                        <a
                            href="{{ $href }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
                        >{{ $document['label'] }}</a>
                    @else
                        <details>
                            <summary class="cursor-pointer font-medium text-zinc-900 underline underline-offset-4 dark:text-zinc-100">
                                {{ $document['label'] }}
                            </summary>
                            <div class="prose prose-sm dark:prose-invert mt-2 max-h-48 max-w-none overflow-y-auto rounded border p-3">
                                {!! $document['html'] !!}
                            </div>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif
