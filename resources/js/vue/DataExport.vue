<script setup lang="ts">
import { useForm, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import AuthenticatedLayout from "./components/AuthenticatedLayout.vue";
import Alert from "./components/Alert.vue";
import Button from "./components/Button.vue";
import { useTranslator } from "./components/useTranslator";

const t = useTranslator();

const props = defineProps<{
    queued: boolean;
    csrfToken: string;
    status: string | null;
    endpoints: { submit: string };
}>();

const form = useForm({});
// Also after the plain form, which comes back to this page: the limit reached.
const page = usePage();
const error = computed(() => page.props.errors?.export);

function requestLink() {
    form.post(props.endpoints.submit, { preserveScroll: true });
}
</script>

<template>
    <AuthenticatedLayout
        :title="t('Export your data')"
        :description="
            t(
                'Download a copy of what your account keeps: logins, devices, linked accounts and more.',
            )
        "
        :status="status"
    >
        <Alert v-if="error" variant="danger">{{ error }}</Alert>

        <form v-if="queued" @submit.prevent="requestLink">
            <Button type="submit" full :processing="form.processing">{{
                t("E-mail me a link to my data")
            }}</Button>
        </form>

        <form v-else method="post" :action="endpoints.submit">
            <input type="hidden" name="_token" :value="csrfToken" />
            <Button type="submit" full>{{ t("Download my data") }}</Button>
        </form>
    </AuthenticatedLayout>
</template>
