<?php

namespace Datalogix\GuardianPrivacy\Support\Terms;

use Closure;
use Datalogix\Guardian\Fortress;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Support\Str;

/**
 * One document users accept, like the terms of use or the privacy policy: shown by its `content`, a Markdown,
 * HTML or PDF file, or fn (Fortress $fortress) => Markdown, a view or HTML, or linked by its `url`. Its
 * `version` may come from a closure too, like the content, when both are kept in the database.
 *
 * @phpstan-consistent-constructor
 */
class TermsDocument
{
    /**
     * The length of the columns the key and the version are kept in.
     */
    public const MAX_LENGTH = 64;

    public function __construct(
        public readonly string $key,
        public readonly string $label,
        protected string|Closure $version,
        protected string|Closure|null $url = null,
        protected string|Closure|null $content = null,
    ) {}

    /**
     * @param  array{label?: string, version?: string|Closure, url?: string|Closure, content?: string|Closure}  $options
     */
    public static function from(string $key, array $options): static
    {
        return new static(
            $key,
            (string) ($options['label'] ?? Str::headline($key)),
            $options['version'] ?? '',
            $options['url'] ?? null,
            $options['content'] ?? null,
        );
    }

    /**
     * What keeps it from being shown, for the configuration to be refused at boot. A closure is not called:
     * it may read the database, not there yet.
     */
    public function problem(): ?string
    {
        return match (true) {
            $this->version === '' => 'has no version',
            mb_strlen($this->key) > static::MAX_LENGTH => 'has a key longer than '.static::MAX_LENGTH.' characters',
            is_string($this->version) && mb_strlen($this->version) > static::MAX_LENGTH => 'has a version longer than '.static::MAX_LENGTH.' characters',
            $this->url === null && $this->content === null => 'has neither content nor URL',
            is_string($this->content) && ! is_file($this->content) => "has content in [{$this->content}], which is not a file",
            default => null,
        };
    }

    public function version(Fortress $fortress): string
    {
        return (string) value($this->version, $fortress);
    }

    public function url(Fortress $fortress): ?string
    {
        $url = value($this->url, $fortress);

        return filled($url) ? (string) $url : null;
    }

    /**
     * The path of the PDF file, served by the plugin to be shown on the page.
     */
    public function pdfPath(): ?string
    {
        return is_string($this->content) && Str::endsWith(Str::lower($this->content), '.pdf') ? $this->content : null;
    }

    /**
     * The content as HTML, none for a PDF: a file or a closure written by the application, so its HTML is kept.
     */
    public function html(Fortress $fortress): ?string
    {
        [$source, $isHtml] = $this->pdfPath() === null ? $this->read($fortress) : [null, false];

        return $source === null || $isHtml ? $source : Str::markdown($source);
    }

    /**
     * What proves which text was accepted: none for a document only linked, whose page may change unseen.
     */
    public function hash(Fortress $fortress): ?string
    {
        [$source] = $this->read($fortress);

        return $source === null ? null : 'sha256:'.hash('sha256', $source);
    }

    /**
     * @param  ?string  $pdfUrl  Where the plugin serves its PDF.
     * @return array{key: string, label: string, version: string, url: ?string, html: ?string, pdf: ?string}
     */
    public function toArray(Fortress $fortress, ?string $pdfUrl = null): array
    {
        return [
            'key' => $this->key,
            'label' => __($this->label),
            'version' => $this->version($fortress),
            'url' => $this->url($fortress),
            'html' => $this->html($fortress),
            'pdf' => $this->pdfPath() === null ? null : $pdfUrl,
        ];
    }

    /**
     * The content as it is written, the bytes of a file or what the closure returns, and whether it is HTML.
     *
     * @return array{0: ?string, 1: bool}
     */
    protected function read(Fortress $fortress): array
    {
        if ($this->content === null) {
            return [null, false];
        }

        if (is_string($this->content)) {
            return [(string) file_get_contents($this->content), Str::endsWith(Str::lower($this->content), ['.html', '.htm'])];
        }

        $content = ($this->content)($fortress);

        return match (true) {
            $content instanceof Htmlable => [$content->toHtml(), true],
            $content instanceof Renderable => [$content->render(), true],
            default => [(string) $content, false],
        };
    }
}
