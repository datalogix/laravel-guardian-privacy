<div class="space-y-6">
    <x-guardian::slot place="accept-terms.top" />

    <tk:form.section
        title:level="1"
        :toast="false"
        :title="__('Accept the terms')"
        :subtitle="__('Please read and accept our terms to continue.')"
    >
        <x-guardian::slot place="accept-terms.before" />

        @foreach ($documents as $document)
            <div class="space-y-2">
                <tk:heading :label="$document['label']" level="2" />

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
                        class="h-96 w-full rounded-lg border border-zinc-200 dark:border-zinc-700"
                        src="{{ $document['pdf'] }}"
                        title="{{ $document['label'] }}"
                    ></iframe>

                    <tk:link
                        :label="__('Open the :document', ['document' => $document['label']])"
                        :href="$document['pdf']"
                        target="_blank"
                    />
                @elseif (filled($document['url'] ?? null))
                    <tk:link
                        :label="__('Read the :document', ['document' => $document['label']])"
                        :href="$document['url']"
                        target="_blank"
                    />
                @endif

                <tk:checkbox
                    :name="'accepted['.$document['key'].']'"
                    :label="__('I have read and accept the :document', ['document' => $document['label']])"
                    required
                />
            </div>
        @endforeach

        <tk:submit :label="__('Accept and continue')" class="w-full" variant="accent" />
    </tk:form.section>

    <x-guardian::slot place="accept-terms.after" />

    @if ($logoutUrl = guardian()->getLogoutUrl())
        <tk:separator />

        <div class="flex justify-center">
            <tk:link :label="__('Log out')" :href="$logoutUrl" />
        </div>
    @endif
</div>
