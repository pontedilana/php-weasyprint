<?php

namespace Pontedilana\PhpWeasyPrint;

/**
 * Use this class to transform a html/an url to a pdf.
 *
 * @author  Manuel Dalla Lana <manuel@pontedilana.it>
 */
class Pdf extends AbstractGenerator
{
    /**
     * CLI flags that do not consume a value, including deprecated flags.
     */
    private const BOOLEAN_OPTIONS = [
        'presentational-hints',
        'pdf-forms',
        'pdf-tags',
        'custom-metadata',
        'uncompressed-pdf',
        'full-fonts',
        'hinting',
        'optimize-images',
        'srgb',
        'info',
        'quiet',
        'verbose',
        'debug',
        'version',
        'no-http-redirects',
        'fail-on-http-errors',
    ];

    /**
     * Options that take an integer in 3.0.
     */
    private const INTEGER_OPTIONS = ['dpi', 'jpeg-quality', 'timeout'];

    /**
     * Options that take one or more values in 3.0.
     */
    private const REPEATABLE_OPTIONS = ['stylesheet', 'attachment', 'attachment-relationship', 'xmp-metadata', 'optimize-size'];

    /**
     * Options removed in 3.0, with what to do instead.
     */
    private const DEPRECATED_OPTIONS = [
        'format' => 'WeasyPrint 53+ only generates PDF, remove it',
        'resolution' => 'WeasyPrint 53+ only generates PDF, remove it',
        'info' => 'use Pdf::getInfo() instead',
        'version' => 'use Pdf::getVersion() instead',
    ];

    /**
     * @var array<string, string>
     *
     * @deprecated since 2.9, removed in 3.0: inline stylesheets always use the .css extension, attachments .temp
     */
    protected array $optionsWithContentCheck = [];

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
        $this->setOptionsWithContentCheck();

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
        foreach ($options as $name => $value) {
            $this->triggerOptionDeprecation($name, $value);
        }

        $options = $this->handleOptions($this->mergeOptions($options));

        parent::generate($input, $output, $options, $overwrite);
    }

    /**
     * {@inheritdoc}
     */
    public function setOption(string $name, $value): self
    {
        $this->triggerOptionDeprecation($name, $value);
        parent::setOption($name, $value);

        return $this;
    }

    public function setTimeout(?int $timeout): self
    {
        parent::setTimeout($timeout);
        $this->setOption('timeout', $timeout);

        return $this;
    }

    public function disableTimeout(): self
    {
        parent::disableTimeout();
        $this->setOption('timeout', null);

        return $this;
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
        [$status, $stdout, $stderr] = $this->executeCommand($command);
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
                unset($options[$option]);

                continue;
            }

            if ('attachment' === $option || 'stylesheet' === $option) {
                $handledOption = $this->handleArrayOptions($option, $value);
                if (\count($handledOption) > 0) {
                    $options[$option] = $handledOption;
                }
            }
        }

        return $options;
    }

    /**
     * @param mixed $value
     *
     * @return list<string>
     */
    private function handleArrayOptions(string $option, $value): array
    {
        if (!\is_array($value)) {
            $value = [$value];
        }

        $returnOptions = [];
        foreach ($value as $item) {
            // is_file() on a stream wrapper reaches the network (ftp://) or deserializes PHAR metadata
            // on PHP < 8 (phar://) before the scheme allow-list applies: only plain paths and file:// URLs are probed.
            $isWrapper = \is_string($item) && false !== \strpos($item, '://') && 0 !== \stripos($item, 'file://');
            $saveToTempFile = ($isWrapper || !$this->isFile($item)) && !$this->isOptionUrl($item);
            $fetchUrlContent = 'attachment' === $option && $this->isOptionUrl($item);
            if ($saveToTempFile || $fetchUrlContent) {
                $fileContent = $fetchUrlContent ? \file_get_contents($item) : $item;
                $returnOptions[] = $this->createTemporaryFile(
                    $fileContent,
                    $this->optionsWithContentCheck[$option] ?? 'temp'
                );
            } else {
                $returnOptions[] = $item;
            }
        }

        return $returnOptions;
    }

    /**
     * Convert option content or url to file if it is needed.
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

    protected function configure(): void
    {
        $this->addOptions([
            // Global options
            'encoding' => null,
            'stylesheet' => [], // repeatable
            'media-type' => null,
            'base-url' => null,
            'attachment' => [], // repeatable
            'presentational-hints' => null,
            'pdf-identifier' => null, // added in WeasyPrint 56.0b1
            'pdf-variant' => null, // added in WeasyPrint 56.0b1
            'pdf-version' => null, // added in WeasyPrint 56.0b1
            'pdf-forms' => null, // added in WeasyPrint 58.0b1
            'pdf-tags' => null, // added in WeasyPrint 66.0
            'custom-metadata' => null, // added in WeasyPrint 56.0b1
            'uncompressed-pdf' => null, // added in WeasyPrint 59.0b1
            'full-fonts' => null, // added in WeasyPrint 59.0b1
            'hinting' => null, // added in WeasyPrint 59.0b1
            'dpi' => null, // added in WeasyPrint 59.0b1
            'jpeg-quality' => null, // added in WeasyPrint 59.0b1
            'optimize-images' => null, // no longer deprecated in WeasyPrint 59.0b1
            'cache-folder' => null, // added in WeasyPrint 59.0b1
            'timeout' => null, // added in WeasyPrint 60.0
            'srgb' => null, // added in WeasyPrint 63.0, replaced by output-intent in 69.0
            'output-intent' => null, // added in WeasyPrint 69.0
            'allowed-protocols' => null, // added in WeasyPrint 67.0
            'attachment-relationship' => null, // added in WeasyPrint 68.0
            'xmp-metadata' => null, // added in WeasyPrint 68.0
            'info' => null, // deprecated since 2.9, use getInfo()
            'quiet' => null,
            'verbose' => null,
            'debug' => null,
            'version' => null, // deprecated since 2.9, use getVersion()
            'no-http-redirects' => null,
            'fail-on-http-errors' => null,
            // Deprecated
            'format' => null, // deprecated in WeasyPrint 53.0b2
            'resolution' => null, // deprecated - png only
            'optimize-size' => null, // added in WeasyPrint 53.0b2, deprecated in 59.0b1
        ]);
    }

    /**
     * Builds the command string.
     *
     * @param string                                    $binary  The binary path/name
     * @param string                                    $input   Url or file location of the page to process
     * @param string                                    $output  File location to the pdf-or-image-to-be
     * @param array<string, bool|int|string|array|null> $options An array of options
     */
    protected function buildCommand(string $binary, string $input, string $output, array $options = []): string
    {
        $command = $this->getEscapedBinary($binary);

        foreach ($options as $key => $option) {
            // Escaping cannot stop a value after a no-value flag being parsed as another option.
            if (\in_array($key, self::BOOLEAN_OPTIONS, true) && null !== $option && !\is_bool($option)) {
                throw new \InvalidArgumentException(\sprintf("The option '%s' accepts only bool or null.", $key));
            }

            if (null === $option || false === $option) {
                continue;
            }

            if (true === $option) {
                $command .= ' --' . $key;
                continue;
            }

            if (\is_array($option)) {
                foreach ($option as $v) {
                    $command .= ' --' . $key . ' ' . \escapeshellarg($v);
                }
            } else {
                switch ($key) {
                    case 'dpi':
                    case 'jpeg-quality':
                    case 'resolution':
                    case 'timeout':
                        $command .= ' --' . $key . ' ' . (int)$option;
                        break;
                    default:
                        $command .= ' --' . $key . ' ' . \escapeshellarg((string)$option);
                        break;
                }
            }
        }

        return $command . (' ' . \escapeshellarg($input) . ' ' . \escapeshellarg($output));
    }

    /**
     * Triggers a silenced deprecation, like Symfony, when a removed option is enabled:
     * an unsilenced one would break applications whose error handler throws.
     *
     * @param mixed $value
     */
    private function triggerOptionDeprecation(string $name, $value): void
    {
        if (null === $value) {
            return;
        }

        if (isset(self::DEPRECATED_OPTIONS[$name])) {
            if (false !== $value) {
                @\trigger_error(\sprintf('Since pontedilana/php-weasyprint 2.9: the "%s" option is deprecated and will be removed in 3.0, %s.', $name, self::DEPRECATED_OPTIONS[$name]), \E_USER_DEPRECATED);
            }

            return;
        }

        // Flags already reject other values; unknown names fail in the parent.
        if (\in_array($name, self::BOOLEAN_OPTIONS, true) || !\array_key_exists($name, $this->getOptions())) {
            return;
        }

        if (\in_array($name, self::INTEGER_OPTIONS, true)) {
            $expected = \is_int($value) || (\is_string($value) && 1 === \preg_match('/\A\d{1,18}\z/', $value)) ? null : 'an integer';
        } elseif (\in_array($name, self::REPEATABLE_OPTIONS, true)) {
            $expected = \is_string($value) || (\is_array($value) && \array_values($value) === $value && \array_filter($value, '\\is_string') === $value) ? null : 'a string, a list of strings';
        } else {
            $expected = \is_string($value) || \is_int($value) || \is_float($value) ? null : 'a string, a number';
        }

        if (null !== $expected) {
            @\trigger_error(\sprintf('Since pontedilana/php-weasyprint 2.10: passing %s to the "%s" option is deprecated, 3.0 accepts only %s or null%s.', \is_scalar($value) ? \var_export($value, true) : \gettype($value), $name, $expected, false === $value || [] === $value ? ' (use null to turn the option off)' : ''), \E_USER_DEPRECATED);
        }
    }

    private function setOptionsWithContentCheck(): void
    {
        $this->optionsWithContentCheck = [
            'stylesheet' => 'css',
        ];
    }
}
