<script setup lang="ts">
import { usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import Checkbox from "../components/Checkbox.vue";
import { useRegisterForm } from "../components/registerForm";
import type { TermsDocument } from "../components/termsDocument";
import { useTranslator } from "../components/useTranslator";

// On the registration form: one checkbox accepting every document of the privacy plugin.
const t = useTranslator();
const page = usePage<{
    termsDocuments?: TermsDocument[];
    termsVersions?: string;
}>();
const form = useRegisterForm();
const documents = computed(() => page.props.termsDocuments ?? []);
// Ticking it sends the versions shown: once one changes, it is no longer ticked.
const accepted = computed({
    get: () =>
        typeof form.fields.terms === "string" &&
        form.fields.terms === page.props.termsVersions,
    set: (isAccepted) => {
        form.fields.terms = isAccepted
            ? (page.props.termsVersions ?? null)
            : null;
    },
});
const error = computed(
    () => (form.errors as Record<string, string | undefined>)["fields.terms"],
);
</script>

<template>
    <div v-if="documents.length" class="space-y-2">
        <Checkbox v-model="accepted" name="terms" :error="error">
            {{ t("I have read and accept:") }}
        </Checkbox>

        <ul class="ml-6 list-disc space-y-1 text-sm">
            <li v-for="document in documents" :key="document.key">
                <a
                    v-if="document.url || document.pdf"
                    :href="(document.url ?? document.pdf)!"
                    target="_blank"
                    rel="noopener"
                    class="font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
                >
                    {{ document.label }}
                </a>
                <details v-else>
                    <summary
                        class="cursor-pointer font-medium text-zinc-900 underline underline-offset-4 dark:text-zinc-100"
                    >
                        {{ document.label }}
                    </summary>
                    <!-- eslint-disable vue/no-v-html -- written by the application -->
                    <div
                        class="prose prose-sm dark:prose-invert mt-2 max-h-48 max-w-none overflow-y-auto rounded border p-3"
                        v-html="document.html"
                    />
                    <!-- eslint-enable vue/no-v-html -->
                </details>
            </li>
        </ul>
    </div>
</template>
