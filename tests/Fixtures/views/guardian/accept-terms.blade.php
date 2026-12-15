<div>
    <x-guardian::slot place="accept-terms.top" />
    <x-guardian::slot place="accept-terms.before" />
    guardian test page: accept-terms {{ collect($documents)->pluck('key')->join(',') }}
    <x-guardian::slot place="accept-terms.after" />
</div>
