<?php

namespace Pontedilana\PhpWeasyPrint;

/**
 * Converts an HTML document to a PDF.
 *
 * @author  Manuel Dalla Lana <manuel@pontedilana.it>
 */
class Pdf extends AbstractGenerator
{
    /**
     * WeasyPrint options and how each one takes its value.
     */
    private const OPTIONS = [
        'encoding' => OptionType::Value,
        'stylesheet' => OptionType::Repeatable,
        'media-type' => OptionType::Value,
        'base-url' => OptionType::Value,
        'attachment' => OptionType::Repeatable,
        'presentational-hints' => OptionType::Flag,
        'pdf-identifier' => OptionType::Value, // added in WeasyPrint 56.0b1
        'pdf-variant' => OptionType::Value, // added in WeasyPrint 56.0b1
        'pdf-version' => OptionType::Value, // added in WeasyPrint 56.0b1
        'pdf-forms' => OptionType::Flag, // added in WeasyPrint 58.0b1
        'pdf-tags' => OptionType::Flag, // added in WeasyPrint 66.0
        'custom-metadata' => OptionType::Flag, // added in WeasyPrint 56.0b1
        'uncompressed-pdf' => OptionType::Flag, // added in WeasyPrint 59.0b1
        'full-fonts' => OptionType::Flag, // added in WeasyPrint 59.0b1
        'hinting' => OptionType::Flag, // added in WeasyPrint 59.0b1
        'dpi' => OptionType::Integer, // added in WeasyPrint 59.0b1
        'jpeg-quality' => OptionType::Integer, // added in WeasyPrint 59.0b1
        'optimize-images' => OptionType::Flag, // no longer deprecated in WeasyPrint 59.0b1
        'cache-folder' => OptionType::Value, // added in WeasyPrint 59.0b1
        'timeout' => OptionType::Integer, // added in WeasyPrint 60.0
        'srgb' => OptionType::Flag, // added in WeasyPrint 63.0, replaced by output-intent in 69.0
        'output-intent' => OptionType::Value, // added in WeasyPrint 69.0
        'allowed-protocols' => OptionType::Value, // added in WeasyPrint 67.0
        'attachment-relationship' => OptionType::Repeatable, // added in WeasyPrint 68.0
        'xmp-metadata' => OptionType::Repeatable, // added in WeasyPrint 68.0
        'optimize-size' => OptionType::Repeatable, // deprecated in WeasyPrint 59, removed in 61
        'quiet' => OptionType::Flag,
        'verbose' => OptionType::Flag,
        'debug' => OptionType::Flag,
        'no-http-redirects' => OptionType::Flag, // added in WeasyPrint 68.0
        'fail-on-http-errors' => OptionType::Flag, // added in WeasyPrint 68.0
    ];

    /**
     * URL schemes the library is allowed to fetch server-side for options that
     * accept URLs (e.g. `attachment`). Restricting these prevents SSRF and local
     * file disclosure (file://, php://, ftp://, ...) through an attacker-controlled
     * option value: a URL with a non-allowed scheme is treated as inline content
     * instead of being fetched.
     *
     * @var list<string>
     */
    private array $allowedSchemes = ['http', 'https'];

    /**
     * {@inheritdoc}
     *
     * @param list<string>|null $allowedSchemes URL schemes allowed for options that accept URLs (e.g. 'http', 'https', 'ftp', 'file'). If null, defaults to ['http', 'https'].
     */
    public function __construct(?string $binary = null, array $options = [], ?array $env = null, ?array $allowedSchemes = null)
    {
        $this->setDefaultExtension('pdf');

        if (null !== $allowedSchemes) {
            $this->allowedSchemes = $allowedSchemes;
        }

        parent::__construct($binary, $options, $env);
    }

    /**
     * {@inheritdoc}
     */
    public function generate(string $input, string $output, array $options = [], bool $overwrite = false): void
    {
        $existingFiles = $this->getTemporaryFiles();
        $processTimeout = $this->getTimeout();
        try {
            // A per-call timeout bounds the process too, as setTimeout() does for the instance.
            $callTimeout = self::toSeconds($options['timeout'] ?? null);
            if (null !== $callTimeout) {
                parent::setTimeout($callTimeout);
            }
            $options = $this->handleOptions($this->mergeOptions($options));

            parent::generate($input, $output, $options, $overwrite);
        } finally {
            parent::setTimeout($processTimeout);
            $this->removeTemporaryFilesAfter($existingFiles);
        }
    }

    public function setTimeout(?int $timeout): self
    {
        parent::setTimeout($timeout);
        $this->setOption('timeout', $timeout);

        return $this;
    }

    public function resetOptions(): void
    {
        parent::resetOptions();
        $this->setTimeout(self::DEFAULT_TIMEOUT);
    }

    /**
     * Returns the WeasyPrint version number, e.g. "70.0", in a form suitable
     * for version_compare().
     *
     * @throws \RuntimeException if the binary is not executable, the process fails or its output holds no version number
     */
    public function getVersion(): string
    {
        $output = $this->getBinaryOutput('--version');
        if (1 !== \preg_match('/\d+\.\d+\S*/', $output, $matches)) {
            throw new \RuntimeException(\sprintf("Could not read the WeasyPrint version from '%s'.", $output));
        }

        return $matches[0];
    }

    /**
     * Returns the output of `weasyprint --info`: system, WeasyPrint, Python and
     * library versions, one per line.
     *
     * @throws \RuntimeException if the binary is not executable or the process fails
     */
    public function getInfo(): string
    {
        return $this->getBinaryOutput('--info');
    }

    /**
     * Runs the binary with a flag that prints information and exits without
     * generating a document.
     */
    private function getBinaryOutput(string $flag): string
    {
        $binary = $this->getBinary();
        if (null === $binary) {
            throw new \LogicException('You must define a binary prior to conversion.');
        }

        $command = $this->getEscapedBinary($binary) . ' ' . $flag;
        [$status, $stdout, $stderr] = $this->executeCommand([$binary, $flag]);
        $this->checkProcessStatus($status, $stdout, $stderr, $command);

        return \trim($stdout);
    }

    /**
     * @param array<string, bool|int|string|array|null> $options
     *
     * @return array<string, bool|int|string|array|null>
     */
    protected function handleOptions(array $options = []): array
    {
        foreach ($options as $option => $value) {
            if (null === $value) {
                // Preserve explicit overrides when the parent merges instance options.
                continue;
            }

            if ('attachment' === $option || 'stylesheet' === $option) {
                $handledOption = $this->handleArrayOptions($option, $value, $options['timeout'] ?? null);
                if (\count($handledOption) > 0) {
                    $options[$option] = $handledOption;
                }
            }
        }

        return $options;
    }

    /**
     * @param mixed $value
     * @param mixed $timeout The WeasyPrint `timeout` option, applied to attachment downloads as well
     *
     * @return list<string>
     */
    private function handleArrayOptions(string $option, $value, $timeout = null): array
    {
        if (!\is_array($value)) {
            $value = [$value];
        }

        $returnOptions = [];
        foreach ($value as $item) {
            // is_file() on a stream wrapper (ftp://, phar://, ...) reaches the network before
            // the scheme allow-list applies: only plain paths and file:// URLs are probed.
            $isWrapper = \is_string($item) && \str_contains($item, '://') && 0 !== \stripos($item, 'file://');
            $saveToTempFile = ($isWrapper || !$this->isFile($item)) && !$this->isOptionUrl($item);
            $fetchUrlContent = 'attachment' === $option && $this->isOptionUrl($item);
            if ($saveToTempFile || $fetchUrlContent) {
                $fileContent = $fetchUrlContent ? $this->download($item, $timeout) : $item;
                $returnOptions[] = $this->createTemporaryFile($fileContent, 'stylesheet' === $option ? 'css' : 'temp');
            } else {
                $returnOptions[] = $item;
            }
        }

        return $returnOptions;
    }

    /**
     * Downloads an option URL within the WeasyPrint `timeout` option, like the
     * requests WeasyPrint makes itself.
     *
     * @param mixed $timeout
     */
    private function download(string $url, $timeout): string
    {
        // shortcut: default_socket_timeout bounds each read, not the whole download or its size; switch to a stream with a deadline if slow-drip servers matter.
        $seconds = self::toSeconds($timeout);
        $previous = null !== $seconds ? \ini_set('default_socket_timeout', (string)$seconds) : false;
        try {
            return $this->getFileContents($url);
        } finally {
            if (false !== $previous) {
                \ini_set('default_socket_timeout', $previous);
            }
        }
    }

    /**
     * Converts a `timeout` option value to whole seconds; null when it sets no limit.
     *
     * @param mixed $timeout
     */
    private static function toSeconds($timeout): ?int
    {
        return \is_numeric($timeout) && $timeout > 0 ? \max(1, (int)$timeout) : null;
    }

    /**
     * Checks whether the option value is a URL with an allowed scheme.
     *
     * @param mixed $option
     */
    protected function isOptionUrl($option): bool
    {
        $url = \parse_url((string)$option);

        return false !== $url
            && isset($url['scheme'])
            && \in_array(\strtolower($url['scheme']), $this->allowedSchemes, true);
    }

    /**
     * Validates an option value against the option type, then against the
     * WeasyPrint allow-list of constrained values. Null turns any option off.
     *
     * @param bool|int|string|array|null $value
     *
     * @throws \InvalidArgumentException if the value is not allowed for the option
     */
    protected function validateOptionValue(string $name, $value): void
    {
        if (null === $value) {
            return;
        }

        // A value WeasyPrint does not expect, such as a string after a flag, would be read as another argument.
        $expected = match (self::OPTIONS[$name] ?? null) {
            OptionType::Flag => \is_bool($value) ? null : 'bool',
            OptionType::Value => \is_string($value) || \is_int($value) || \is_float($value) ? null : 'a string, a number',
            // A cast would silently turn '1e30', 0.5, NAN or more than 18 digits into another number.
            OptionType::Integer => \is_int($value) || (\is_string($value) && 1 === \preg_match('/\A\d{1,18}\z/', $value)) ? null : 'an integer',
            OptionType::Repeatable => \is_string($value) || (\is_array($value) && \array_is_list($value) && \array_filter($value, '\\is_string') === $value) ? null : 'a string, a list of strings',
            null => null,
        };
        if (null !== $expected) {
            throw new \InvalidArgumentException(\sprintf("The option '%s' accepts only %s or null.", $name, $expected));
        }

        if (\is_bool($value)) {
            return;
        }

        $values = \is_array($value) ? $value : [$value];

        foreach ($values as $item) {
            if (!WeasyPrintOptionValues::isAllowed($name, $item)) {
                throw new \InvalidArgumentException(\sprintf("The value '%s' is not allowed for option '%s'. Allowed values: '%s'.", (string)$item, $name, \implode("', '", WeasyPrintOptionValues::getAllowedValues($name))));
            }
        }
    }

    protected function configure(): void
    {
        foreach (self::OPTIONS as $name => $type) {
            $this->addOption($name, OptionType::Repeatable === $type ? [] : null);
        }
    }

    /**
     * @param array<string, bool|int|string|array|null> $options
     *
     * @return list<string>
     */
    protected function buildCommandArray(string $binary, string $input, string $output, array $options = []): array
    {
        return parent::buildCommandArray($binary, $input, $output, $this->normalizeNumericOptions($options));
    }

    /**
     * @param array<string, bool|int|string|array|null> $options
     *
     * @return array<string, bool|int|string|array|null>
     */
    private function normalizeNumericOptions(array $options): array
    {
        foreach ($options as $name => $value) {
            if (null !== $value && OptionType::Integer === (self::OPTIONS[$name] ?? null)) {
                $options[$name] = (int)$value;
            }
        }

        return $options;
    }

    /**
     * @param array<string, bool|int|string|array|null> $options
     */
    protected function buildCommand(string $binary, string $input, string $output, array $options = []): string
    {
        return parent::buildCommand($binary, $input, $output, $this->normalizeNumericOptions($options));
    }
}
