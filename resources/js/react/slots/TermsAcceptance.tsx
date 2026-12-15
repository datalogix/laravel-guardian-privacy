import { usePage } from "@inertiajs/react";
import Checkbox from "../components/Checkbox";
import { useRegisterForm } from "../components/registerForm";
import type { TermsDocument } from "../components/termsDocument";
import { useTranslator } from "../components/useTranslator";

// On the registration form: one checkbox accepting every document of the privacy plugin.
export default function TermsAcceptance() {
    const t = useTranslator();
    const { termsDocuments: documents = [], termsVersions: versions = null } =
        usePage<{ termsDocuments?: TermsDocument[]; termsVersions?: string }>()
            .props;
    const { data, setData, errors } = useRegisterForm();

    if (documents.length === 0) {
        return null;
    }

    return (
        <div className="space-y-2">
            <Checkbox
                name="terms"
                // Ticking it sends the versions shown: once one changes, it is no longer ticked.
                checked={versions !== null && data.fields.terms === versions}
                onChange={(checked) =>
                    setData("fields", {
                        ...data.fields,
                        terms: checked ? versions : null,
                    })
                }
                error={
                    (errors as Record<string, string | undefined>)[
                        "fields.terms"
                    ]
                }
            >
                {t("I have read and accept:")}
            </Checkbox>

            <ul className="ml-6 list-disc space-y-1 text-sm">
                {documents.map((document) => (
                    <li key={document.key}>
                        {document.url || document.pdf ? (
                            <a
                                href={(document.url ?? document.pdf)!}
                                target="_blank"
                                rel="noopener"
                                className="font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
                            >
                                {document.label}
                            </a>
                        ) : (
                            <details>
                                <summary className="cursor-pointer font-medium text-zinc-900 underline underline-offset-4 dark:text-zinc-100">
                                    {document.label}
                                </summary>
                                <div
                                    className="prose prose-sm dark:prose-invert mt-2 max-h-48 max-w-none overflow-y-auto rounded border p-3"
                                    // eslint-disable-next-line @eslint-react/dom-no-dangerously-set-innerhtml -- written by the application
                                    dangerouslySetInnerHTML={{
                                        __html: document.html ?? "",
                                    }}
                                />
                            </details>
                        )}
                    </li>
                ))}
            </ul>
        </div>
    );
}
