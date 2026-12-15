import { useForm, usePage } from "@inertiajs/react";
import type { FormEvent } from "react";
import AuthenticatedLayout from "./components/AuthenticatedLayout";
import Alert from "./components/Alert";
import Button from "./components/Button";
import { useTranslator } from "./components/useTranslator";

interface Props {
    queued: boolean;
    csrfToken: string;
    status: string | null;
    endpoints: { submit: string };
}

export default function DataExport({
    queued,
    csrfToken,
    status,
    endpoints,
}: Props) {
    const t = useTranslator();

    const { post, processing } = useForm({});
    // Also after the plain form, which comes back to this page: the limit reached.
    const error = usePage().props.errors?.export;

    function requestLink(event: FormEvent) {
        event.preventDefault();
        post(endpoints.submit, { preserveScroll: true });
    }

    return (
        <AuthenticatedLayout
            title={t("Export your data")}
            description={t(
                "Download a copy of what your account keeps: logins, devices, linked accounts and more.",
            )}
            status={status}
        >
            {error && <Alert variant="danger">{error}</Alert>}

            {queued ? (
                <form onSubmit={requestLink}>
                    <Button type="submit" full processing={processing}>
                        {t("E-mail me a link to my data")}
                    </Button>
                </form>
            ) : (
                <form method="post" action={endpoints.submit}>
                    <input type="hidden" name="_token" value={csrfToken} />
                    <Button type="submit" full>
                        {t("Download my data")}
                    </Button>
                </form>
            )}
        </AuthenticatedLayout>
    );
}
