import { useForm } from "@inertiajs/react";
import type { FormEvent } from "react";
import Alert from "./components/Alert";
import AuthenticatedLayout from "./components/AuthenticatedLayout";
import Button from "./components/Button";
import Field from "./components/Field";
import { useTranslator } from "./components/useTranslator";

interface Props {
    confirmationValue: string;
    status: string | null;
    endpoints: { submit: string };
}

export default function DeleteAccount({
    confirmationValue,
    status,
    endpoints,
}: Props) {
    const t = useTranslator();

    const { data, setData, post, processing, errors } = useForm({
        confirmation: "",
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(endpoints.submit);
    }

    return (
        <AuthenticatedLayout
            title={t("Delete account")}
            description={t(
                "Your account and its data will be deleted for good. This cannot be undone.",
            )}
            status={status}
        >
            <Alert variant="danger">
                {t(
                    "You will be logged out, and nobody will be able to log in to this account again.",
                )}
            </Alert>

            <form className="space-y-4" onSubmit={submit}>
                <Field
                    name="confirmation"
                    label={t("Type :value to confirm", {
                        value: confirmationValue,
                    })}
                    autoComplete="off"
                    value={data.confirmation}
                    onChange={(value) => setData("confirmation", value)}
                    error={errors.confirmation}
                />

                <Button
                    type="submit"
                    variant="danger"
                    full
                    processing={processing}
                >
                    {t("Delete account")}
                </Button>
            </form>
        </AuthenticatedLayout>
    );
}
