<div>
    <x-guardian::slot place="data-export.top" />
    <x-guardian::slot place="data-export.before" />
    guardian test page: data-export {{ $queued ? 'queued' : 'download' }}
    <x-guardian::slot place="data-export.after" />
</div>
