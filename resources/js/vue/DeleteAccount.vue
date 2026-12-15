<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import Alert from "./components/Alert.vue";
import AuthenticatedLayout from "./components/AuthenticatedLayout.vue";
import Button from "./components/Button.vue";
import Field from "./components/Field.vue";
import { useTranslator } from "./components/useTranslator";

const t = useTranslator();

const props = defineProps<{
    confirmationValue: string;
    status: string | null;
    endpoints: { submit: string };
}>();

const form = useForm({ confirmation: "" });

function submit() {
    form.post(props.endpoints.submit);
}
</script>

<template>
    <AuthenticatedLayout
        :title="t('Delete account')"
        :description="
            t(
                'Your account and its data will be deleted for good. This cannot be undone.',
            )
        "
        :status="status"
    >
        <Alert variant="danger">{{
            t(
                "You will be logged out, and nobody will be able to log in to this account again.",
            )
        }}</Alert>

        <form class="space-y-4" @submit.prevent="submit">
            <Field
                v-model="form.confirmation"
                name="confirmation"
                :label="
                    t('Type :value to confirm', { value: confirmationValue })
                "
                autocomplete="off"
                :error="form.errors.confirmation"
            />

            <Button
                type="submit"
                variant="danger"
                full
                :processing="form.processing"
                >{{ t("Delete account") }}</Button
            >
        </form>
    </AuthenticatedLayout>
</template>
