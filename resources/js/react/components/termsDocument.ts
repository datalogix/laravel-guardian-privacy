/**
 * A document users accept, as the privacy plugin sends it: its content as HTML, the URL of its PDF, or a link to it.
 */
export interface TermsDocument {
    key: string;
    label: string;
    version: string;
    url: string | null;
    html: string | null;
    pdf: string | null;
}
