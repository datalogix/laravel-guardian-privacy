<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import AuthLayout from "./components/AuthLayout.vue";
import Button from "./components/Button.vue";
import Checkbox from "./components/Checkbox.vue";
import { useTranslator } from "./components/useTranslator";
import type { TermsDocument } from "./components/termsDocument";

const t = useTranslator();

const props = defineProps<{
    documents: TermsDocument[];
    logoutUrl: string | null;
    status: string | null;
    endpoints: { submit: string };
}>();

const form = useForm({
    accepted: Object.fromEntries(
        props.documents.map((document) => [document.key, false]),
    ) as Record<string, boolean>,
});

function submit() {
    // The versions shown: one changed meanwhile is shown again before being accepted.
    form.transform((data) => ({
        ...data,
        versions: Object.fromEntries(
            props.documents.map((document) => [document.key, document.version]),
        ),
    })).post(props.endpoints.submit);
}

function error(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[
        `accepted.${key}`
    ];
}
</script>

<template>
    <AuthLayout
        :title="t('Accept the terms')"
        :description="t('Please read and accept our terms to continue.')"
        :status="status"
    >
        <form class="space-y-6" @submit.prevent="submit">
            <section
                v-for="document in documents"
                :key="document.key"
                class="space-y-2"
            >
                <h3
                    class="text-sm font-semibold text-zinc-900 dark:text-zinc-100"
                >
                    {{ document.label }}
                </h3>

                <!-- eslint-disable vue/no-v-html -- written by the application -->
                <div
                    v-if="document.html"
                    class="prose prose-sm dark:prose-invert max-h-64 max-w-none overflow-y-auto rounded-lg border border-zinc-200 p-4 dark:border-zinc-700"
                    tabindex="0"
                    v-html="document.html"
                />
                <!-- eslint-enable vue/no-v-html -->
                <template v-else-if="document.pdf">
                    <iframe
                        :src="document.pdf"
                        :title="document.label"
                        class="h-96 w-full rounded-lg border border-zinc-200 dark:border-zinc-700"
                    />
                    <a
                        :href="document.pdf"
                        target="_blank"
                        rel="noopener"
                        class="text-sm font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
                    >
                        {{
                            t("Open the :document", {
                                document: document.label,
                            })
                        }}
                    </a>
                </template>
                <a
                    v-else-if="document.url"
                    :href="document.url"
                    target="_blank"
                    rel="noopener"
                    class="text-sm font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
                >
                    {{ t("Read the :document", { document: document.label }) }}
                </a>

                <Checkbox
                    :model-value="form.accepted[document.key] ?? false"
                    :name="`accepted.${document.key}`"
                    :error="error(document.key)"
                    @update:model-value="
                        (accepted: boolean) =>
                            (form.accepted[document.key] = accepted)
                    "
                >
                    {{
                        t("I have read and accept the :document", {
                            document: document.label,
                        })
                    }}
                </Checkbox>
            </section>

            <Button type="submit" full :processing="form.processing">{{
                t("Accept and continue")
            }}</Button>
        </form>

        <template v-if="logoutUrl" #footer>
            <Link
                :href="logoutUrl"
                method="post"
                as="button"
                type="button"
                class="font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
            >
                {{ t("Log out") }}
            </Link>
        </template>
    </AuthLayout>
</template>
