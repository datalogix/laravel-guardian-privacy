<x-guardian::card
    page="data-export"
    :title="__('Export your data')"
    :description="__('Download a copy of what your account keeps: logins, devices, linked accounts and more.')"
>
    <x-guardian::form wire:submit="submit">
        <x-guardian::button type="submit" full>
            {{ $queued ? __('E-mail me a link to my data') : __('Download my data') }}
        </x-guardian::button>
    </x-guardian::form>
</x-guardian::card>
