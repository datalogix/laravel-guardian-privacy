<x-guardian::card
    page="delete-account"
    :title="__('Delete account')"
    :description="__('Your account and its data will be deleted for good. This cannot be undone.')"
>
    <x-guardian::alert
        variant="danger"
        :live="false"
    >{{ __('You will be logged out, and nobody will be able to log in to this account again.') }}</x-guardian::alert>

    <x-guardian::form wire:submit="submit">
        <x-guardian::field
            :label="__('Type :value to confirm', ['value' => $confirmationValue])"
            name="confirmation"
            autocomplete="off"
        />

        <x-guardian::button type="submit" variant="danger" full>{{ __('Delete account') }}</x-guardian::button>
    </x-guardian::form>
</x-guardian::card>
