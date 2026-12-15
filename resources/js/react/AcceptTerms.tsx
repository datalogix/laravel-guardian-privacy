import { Link, useForm } from "@inertiajs/react";
import type { FormEvent } from "react";
import AuthLayout from "./components/AuthLayout";
import Button from "./components/Button";
import Checkbox from "./components/Checkbox";
import type { TermsDocument } from "./components/termsDocument";
import { useTranslator } from "./components/useTranslator";

interface Props {
    documents: TermsDocument[];
    logoutUrl: string | null;
    status: string | null;
    endpoints: { submit: string };
}

export default function AcceptTerms({
    documents,
    logoutUrl,
    status,
    endpoints,
}: Props) {
    const t = useTranslator();

    const { data, setData, post, processing, errors, transform } = useForm({
        accepted: Object.fromEntries(
            documents.map((document) => [document.key, false]),
        ) as Record<string, boolean>,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        // The versions shown: one changed meanwhile is shown again before being accepted.
        transform((payload) => ({
            ...payload,
            versions: Object.fromEntries(
                documents.map((document) => [document.key, document.version]),
            ),
        }));
        post(endpoints.submit);
    }

    return (
        <AuthLayout
            title={t("Accept the terms")}
            description={t("Please read and accept our terms to continue.")}
            status={status}
            footer={
                logoutUrl && (
                    <Link
                        href={logoutUrl}
                        method="post"
                        as="button"
                        type="button"
                        className="font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
                    >
                        {t("Log out")}
                    </Link>
                )
            }
        >
            <form className="space-y-6" onSubmit={submit}>
                {documents.map((document) => (
                    <section key={document.key} className="space-y-2">
                        <h3 className="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                            {document.label}
                        </h3>

                        {document.html ? (
                            <div
                                className="prose prose-sm dark:prose-invert max-h-64 max-w-none overflow-y-auto rounded-lg border border-zinc-200 p-4 dark:border-zinc-700"
                                tabIndex={0}
                                // eslint-disable-next-line @eslint-react/dom-no-dangerously-set-innerhtml -- written by the application
                                dangerouslySetInnerHTML={{
                                    __html: document.html,
                                }}
                            />
                        ) : document.pdf ? (
                            <>
                                <iframe
                                    src={document.pdf}
                                    title={document.label}
                                    className="h-96 w-full rounded-lg border border-zinc-200 dark:border-zinc-700"
                                />
                                <a
                                    href={document.pdf}
                                    target="_blank"
                                    rel="noopener"
                                    className="text-sm font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
                                >
                                    {t("Open the :document", {
                                        document: document.label,
                                    })}
                                </a>
                            </>
                        ) : (
                            document.url && (
                                <a
                                    href={document.url}
                                    target="_blank"
                                    rel="noopener"
                                    className="text-sm font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
                                >
                                    {t("Read the :document", {
                                        document: document.label,
                                    })}
                                </a>
                            )
                        )}

                        <Checkbox
                            name={`accepted.${document.key}`}
                            checked={data.accepted[document.key] ?? false}
                            onChange={(checked) =>
                                setData("accepted", {
                                    ...data.accepted,
                                    [document.key]: checked,
                                })
                            }
                            error={
                                (errors as Record<string, string | undefined>)[
                                    `accepted.${document.key}`
                                ]
                            }
                        >
                            {t("I have read and accept the :document", {
                                document: document.label,
                            })}
                        </Checkbox>
                    </section>
                ))}

                <Button type="submit" full processing={processing}>
                    {t("Accept and continue")}
                </Button>
            </form>
        </AuthLayout>
    );
}
