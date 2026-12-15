<div class="space-y-6">
    <x-guardian::slot place="data-export.top" />

    <tk:form.section
        title:level="1"
        :toast="false"
        :title="__('Export your data')"
        :subtitle="__('Download a copy of what your account keeps: logins, devices, linked accounts and more.')"
    >
        <x-guardian::slot place="data-export.before" />

        <tk:submit
            :label="$queued ? __('E-mail me a link to my data') : __('Download my data')"
            class="w-full"
            variant="accent"
        />
    </tk:form.section>

    <x-guardian::slot place="data-export.after" />
</div>
