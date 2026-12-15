<div class="space-y-6">
    <x-guardian::slot place="delete-account.top" />

    <tk:form.section
        title:level="1"
        :toast="false"
        :title="__('Delete account')"
        :subtitle="__('Your account and its data will be deleted for good. This cannot be undone.')"
    >
        <x-guardian::slot place="delete-account.before" />

        <tk:alert
            :message="__('You will be logged out, and nobody will be able to log in to this account again.')"
            type="danger"
            role="note"
            aria-live="off"
        />

        <tk:input
            :label="__('Type :value to confirm', ['value' => $confirmationValue])"
            name="confirmation"
            required
            autocomplete="off"
        />

        <tk:submit :label="__('Delete account')" class="w-full" variant="danger" />
    </tk:form.section>

    <x-guardian::slot place="delete-account.after" />
</div>
