<?php

namespace Pontedilana\PhpWeasyPrint\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pontedilana\PhpWeasyPrint\Enum\MediaType;
use Pontedilana\PhpWeasyPrint\Enum\PdfVariant;
use Pontedilana\PhpWeasyPrint\Enum\PdfVersion;
use Pontedilana\PhpWeasyPrint\Pdf;
use Pontedilana\PhpWeasyPrint\Tests\PdfSpy;
use Pontedilana\PhpWeasyPrint\WeasyPrintOptionValues;

#[CoversClass(Pdf::class)]
#[CoversMethod(\Pontedilana\PhpWeasyPrint\AbstractGenerator::class, 'buildCommandArray')]
#[CoversMethod(\Pontedilana\PhpWeasyPrint\AbstractGenerator::class, 'setOption')]
#[CoversClass(WeasyPrintOptionValues::class)]
#[CoversMethod(\Pontedilana\PhpWeasyPrint\AbstractGenerator::class, 'mergeOptions')]
#[CoversMethod(\Pontedilana\PhpWeasyPrint\AbstractGenerator::class, 'normalizeOptionValue')]
class PdfTest extends TestCase
{
    // The executed command is now an argument array joined with spaces (no shell escaping),
    // so quotes are optional: this keeps the regexes valid whether or not a value is quoted.
    public const SHELL_ARG_QUOTE_REGEX = '(?:"|\')?';

    protected function tearDown(): void
    {
        $directory = __DIR__ . '/i-dont-exist';

        if (\file_exists($directory)) {
            $iterator = new \RecursiveDirectoryIterator(
                $directory,
                \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::UNIX_PATHS
            );

            foreach ($iterator as $item) {
                \unlink((string)$item);
            }

            \rmdir($directory);
        }

        $htmlFiles = new \CallbackFilterIterator(
            new \DirectoryIterator(__DIR__),
            static function($filename) {
                return 1 === \preg_match('/\.html$/', $filename);
            }
        );

        foreach ($htmlFiles as $file) {
            \unlink($file->getPathname());
        }
    }

    public function testCreateInstance(): void
    {
        $testObject = new Pdf();
        /** @phpstan-ignore-next-line */
        $this->assertInstanceOf(Pdf::class, $testObject);
    }

    public function testThatSomethingUsingTmpFolder(): void
    {
        $q = self::SHELL_ARG_QUOTE_REGEX;
        $testObject = new PdfSpy();
        $testObject->setTemporaryFolder(__DIR__);

        $testObject->getOutputFromHtml('<html></html>', ['stylesheet' => 'html {font-size: 16px;}']);
        $this->assertMatchesRegularExpression('/' . $q . 'emptyBinary' . $q . ' --stylesheet=' . $q . '.*' . $q . ' --timeout=\d* ' . $q . '.*' . $q . ' ' . $q . '.*' . $q . '/', $testObject->getLastCommand());
    }

    public function testThatSomethingUsingNonexistentTmpFolder(): void
    {
        $temporaryFolder = \sys_get_temp_dir() . '/i-dont-exist';

        $testObject = new PdfSpy();
        $testObject->setTemporaryFolder($temporaryFolder);

        $testObject->getOutputFromHtml('<html></html>', ['stylesheet' => 'html {font-size: 16px;}']);

        $this->assertDirectoryExists($temporaryFolder);
    }

    #[DataProvider('dataOptions')]
    public function testOptions(array $options, string $expectedRegex): void
    {
        $testObject = new PdfSpy();
        $testObject->getOutputFromHtml('<html></html>', $options);
        // fwrite(\STDERR, print_r($testObject->getLastCommand() . "\n\n", true));
        $this->assertMatchesRegularExpression($expectedRegex, $testObject->getLastCommand());
    }

    public function testAttachmentUrlsPreserveDownloadedContents(): void
    {
        $pdf = new PdfSpy();
        $pdf->getOutputFromHtml('<html></html>', ['attachment' => [
            'https://example.test/attachment-one.txt',
            'https://example.test/attachment-two.txt',
        ]]);

        $this->assertSame([
            \file_get_contents(__DIR__ . '/../Fixture/attachment-one.txt'),
            \file_get_contents(__DIR__ . '/../Fixture/attachment-two.txt'),
        ], $pdf->getAttachmentContents());
    }

    public function testPerCallTimeoutAlsoBoundsTheProcess(): void
    {
        $pdf = new class extends PdfSpy {
            /** @var list<int|null> */
            public array $processTimeouts = [];

            protected function executeCommand(array $command): array
            {
                $this->processTimeouts[] = $this->getTimeout();

                return parent::executeCommand($command);
            }
        };

        $pdf->getOutputFromHtml('<html></html>', ['timeout' => '60']);
        $pdf->getOutputFromHtml('<html></html>', ['timeout' => null]);
        $pdf->getOutputFromHtml('<html></html>');

        // null disables only WeasyPrint's timeout: the instance process timeout stays.
        $this->assertSame([60, 10, 10], $pdf->processTimeouts);
        $this->assertSame(10, $pdf->getTimeout());
    }

    public function testPerCallTimeoutIsRestoredWhenGenerationFails(): void
    {
        $pdf = new class(\PHP_BINARY) extends Pdf {
            protected function executeCommand(array $command): array
            {
                throw new \RuntimeException('Process failed to start.');
            }
        };

        try {
            $pdf->getOutputFromHtml('<html></html>', ['timeout' => 60]);
            $this->fail('The process failure must be reported.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Process failed to start.', $exception->getMessage());
        }
        $this->assertSame(10, $pdf->getTimeout());
    }

    public function testAttachmentDownloadsAreBoundByTheTimeoutOption(): void
    {
        $pdf = new class extends PdfSpy {
            public ?string $socketTimeout = null;

            protected function getFileContents(string $filename): string
            {
                if (\str_starts_with($filename, 'https://')) {
                    $this->socketTimeout = (string)\ini_get('default_socket_timeout');
                }

                return parent::getFileContents($filename);
            }
        };
        $before = \ini_get('default_socket_timeout');
        $pdf->getOutputFromHtml('<html></html>', [
            'timeout' => 7,
            'attachment' => 'https://example.test/attachment-one.txt',
        ]);

        $this->assertSame('7', $pdf->socketTimeout);
        $this->assertSame($before, \ini_get('default_socket_timeout'));
    }

    public function testVersionAndInfoReturnTheBinaryOutput(): void
    {
        $pdf = new class(\PHP_BINARY) extends Pdf {
            /** @var list<list<string>> */
            public array $commands = [];

            protected function executeCommand(array $command): array
            {
                $this->commands[] = $command;

                return [0, "WeasyPrint version 70.0\n", ''];
            }
        };

        $this->assertSame('70.0', $pdf->getVersion());
        $this->assertSame('WeasyPrint version 70.0', $pdf->getInfo());
        $this->assertSame([[\PHP_BINARY, '--version'], [\PHP_BINARY, '--info']], $pdf->commands);
    }

    public function testVersionFailsWhenTheOutputHoldsNoVersionNumber(): void
    {
        $pdf = new class(\PHP_BINARY) extends Pdf {
            protected function executeCommand(array $command): array
            {
                return [0, 'not a version', ''];
            }
        };

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Could not read the WeasyPrint version from 'not a version'.");
        $pdf->getVersion();
    }

    public function testVersionFailsWhenTheProcessFails(): void
    {
        $pdf = new class(\PHP_BINARY) extends Pdf {
            protected function executeCommand(array $command): array
            {
                return [1, '', 'boom'];
            }
        };

        $this->expectException(\RuntimeException::class);
        $pdf->getVersion();
    }

    /**
     * @param array<string, bool|array|null> $overrides
     */
    #[DataProvider('disabledOptionValues')]
    public function testPerCallOptionsCanDisableInstanceOptions(array $overrides): void
    {
        $pdf = new PdfSpy();
        $pdf->setOptions([
            'timeout' => 30,
            'stylesheet' => 'h1 { color: navy; }',
            'attachment' => 'Attachment content',
            'presentational-hints' => true,
        ]);
        $instanceOptions = $pdf->getOptions();
        $pdf->getOutputFromHtml('<h1>Test</h1>', $overrides);

        foreach (['timeout', 'stylesheet', 'attachment', 'presentational-hints'] as $option) {
            $this->assertStringNotContainsString('--' . $option, $pdf->getLastCommand());
        }
        $this->assertSame($instanceOptions, $pdf->getOptions());

        $pdf->getOutputFromHtml('<h1>Next call</h1>');
        foreach (['timeout', 'stylesheet', 'attachment', 'presentational-hints'] as $option) {
            $this->assertStringContainsString('--' . $option, $pdf->getLastCommand());
        }
    }

    public static function disabledOptionValues(): array
    {
        $null = ['timeout' => null, 'stylesheet' => null, 'attachment' => null, 'presentational-hints' => null];

        return [
            'null' => [$null],
            'false flag, empty lists' => [['stylesheet' => [], 'attachment' => [], 'presentational-hints' => false] + $null],
        ];
    }

    public static function dataOptions(): array
    {
        $q = self::SHELL_ARG_QUOTE_REGEX;

        return [
            '0 - no options' => [
                [],
                '/' . $q . 'emptyBinary' . $q . ' --timeout=\d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '1 - pass a single stylesheet URL' => [
                ['stylesheet' => 'https://google.com'],
                '/' . $q . 'emptyBinary' . $q . ' --stylesheet=' . $q . 'https:\/\/google\.com' . $q . ' --timeout=\d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '2 - pass a single stylesheet file' => [
                ['stylesheet' => __DIR__ . '/../Fixture/style1.css'],
                '/' . $q . 'emptyBinary' . $q . ' --stylesheet=' . $q . \preg_quote(__DIR__ . '/../Fixture/style1.css', '/') . $q . ' --timeout=\d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '3 - pass two stylesheet files' => [
                ['stylesheet' => [__DIR__ . '/../Fixture/style1.css', __DIR__ . '/../Fixture/style2.css']],
                '/' . $q . 'emptyBinary' . $q . ' --stylesheet=' . $q . \preg_quote(__DIR__ . '/../Fixture/style1.css', '/') . $q . ' '
                . '--stylesheet=' . $q . \preg_quote(__DIR__ . '/../Fixture/style2.css', '/') . $q . ' --timeout=\d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '4 - pass one stylesheet file and one inline css' => [
                ['stylesheet' => [__DIR__ . '/../Fixture/style1.css', 'html {font-size: 24px;}']],
                '/' . $q . 'emptyBinary' . $q . ' --stylesheet=' . $q . \preg_quote(__DIR__ . '/../Fixture/style1.css', '/') . $q . ' '
                . '--stylesheet=' . $q . '.*php_weasyprint.*\.css' . $q . ' --timeout=\d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '5 - save the given stylesheet CSS string into a temporary file and pass that filename' => [
                ['stylesheet' => 'html {font-size: 16px;}'],
                '/' . $q . 'emptyBinary' . $q . ' --stylesheet=' . $q . '.*\.css' . $q . ' --timeout=\d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '6 - save the content of the given attachment URL to a file and pass that filename' => [
                ['attachment' => 'https://example.test/attachment-one.txt'],
                '/' . $q . 'emptyBinary' . $q . ' --attachment=' . $q . '.*php_weasyprint.*\.temp' . $q . ' --timeout=\d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '7 - save the content of multiple attachment URLs to files and pass those filenames' => [
                ['attachment' => ['https://example.test/attachment-one.txt', 'https://example.test/attachment-two.txt']],
                '/' . $q . 'emptyBinary' . $q . ' --attachment=' . $q . '.*php_weasyprint.*\.temp' . $q . ' --attachment=' . $q . '.*php_weasyprint.*\.temp' . $q . ' --timeout=\d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '8 - set integer, string, and boolean options' => [
                ['pdf-variant' => 'pdf/ua-1', 'dpi' => 300, 'timeout' => 60, 'srgb' => true],
                '/' . $q . 'emptyBinary' . $q . ' --pdf-variant=' . $q . 'pdf\/ua-1' . $q . ' --dpi=300 --timeout=60 --srgb ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],
            '9 - new boolean options' => [
                ['no-http-redirects' => true, 'fail-on-http-errors' => true, 'verbose' => true, 'debug' => true],
                '/' . $q . 'emptyBinary' . $q . ' --timeout=\d* --verbose --debug --no-http-redirects --fail-on-http-errors ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],
            '10 - output intent option' => [
                ['output-intent' => 'device-cmyk'],
                '/' . $q . 'emptyBinary' . $q . ' --timeout=\d* --output-intent=' . $q . 'device-cmyk' . $q . ' ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],
        ];
    }

    public function testSetTimeoutConfiguresBothProcessAndWeasyPrintTimeout(): void
    {
        $testObject = new PdfSpy();
        $testObject->setTimeout(30);
        $testObject->getOutputFromHtml('<html></html>');

        // Verify that --timeout=30 is in the command
        $this->assertMatchesRegularExpression('/--timeout=30/', $testObject->getLastCommand());
    }

    public function testDisableTimeout(): void
    {
        $testObject = new PdfSpy();
        $testObject->disableTimeout();
        $testObject->getOutputFromHtml('<html></html>');

        $q = self::SHELL_ARG_QUOTE_REGEX;
        $expectedRegex = '/' . $q . 'emptyBinary' . $q . ' ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/';

        $this->assertMatchesRegularExpression($expectedRegex, $testObject->getLastCommand());

        $testObject2 = new PdfSpy();
        $testObject2->setOption('timeout', null);
        $testObject2->getOutputFromHtml('<html></html>');

        $this->assertMatchesRegularExpression($expectedRegex, $testObject2->getLastCommand());
    }

    public function testResetOptionsRestoresBothTimeouts(): void
    {
        $pdf = new PdfSpy();
        $pdf->setTimeout(30);
        $pdf->setOption('media-type', 'screen');
        $pdf->resetOptions();

        $this->assertSame(\Pontedilana\PhpWeasyPrint\AbstractGenerator::DEFAULT_TIMEOUT, $pdf->getOptions()['timeout']);
        $this->assertNull($pdf->getOptions()['media-type']);
        $timeout = new \ReflectionProperty(\Pontedilana\PhpWeasyPrint\AbstractGenerator::class, 'timeout');
        $this->assertSame(\Pontedilana\PhpWeasyPrint\AbstractGenerator::DEFAULT_TIMEOUT, $timeout->getValue($pdf));

        $pdf->getOutputFromHtml('<html></html>');
        $this->assertMatchesRegularExpression('/--timeout=10/', $pdf->getLastCommand());
    }

    public function testRemovesLocalFilesOnDestruct(): void
    {
        $pdf = new PdfSpy();
        $method = new \ReflectionMethod($pdf, 'createTemporaryFile');
        $method->invoke($pdf, 'test', $pdf->getDefaultExtension());
        $this->assertCount(1, $pdf->getTemporaryFiles());
        $file = $pdf->getTemporaryFiles()[0];
        $this->assertFileExists($file);
        $pdf->__destruct();
        $this->assertFileDoesNotExist($file);
    }

    public function testBuildCommandHandlesIntegerOptions(): void
    {
        $pdf = new PdfSpy();
        $method = new \ReflectionMethod($pdf, 'buildCommand');

        $command = $method->invoke($pdf, \PHP_BINARY, 'input.html', 'output.pdf', [
            'dpi' => 300,
            'jpeg-quality' => 85,
            'timeout' => 60,
        ]);

        $this->assertStringContainsString('--dpi=' . \escapeshellarg('300'), $command);
        $this->assertStringContainsString('--jpeg-quality=' . \escapeshellarg('85'), $command);
        $this->assertStringContainsString('--timeout=' . \escapeshellarg('60'), $command);
    }

    public function testNumericOptionsMatchTheDisplayedCommand(): void
    {
        $pdf = new PdfSpy();
        $pdf->setOptions(['dpi' => '300', 'jpeg-quality' => 85, 'timeout' => '60']);
        $method = new \ReflectionMethod($pdf, 'buildCommandArray');

        $this->assertSame(
            ['emptyBinary', '--dpi=300', '--jpeg-quality=85', '--timeout=60', '--', 'input.html', 'output.pdf'],
            $method->invoke($pdf, 'emptyBinary', 'input.html', 'output.pdf', $pdf->getOptions())
        );
        $this->assertSame(
            "'emptyBinary' --dpi='300' --jpeg-quality='85' --timeout='60' -- 'input.html' 'output.pdf'",
            $pdf->getCommand('input.html', 'output.pdf')
        );
    }

    public function testOptionValuesAndPathsCannotStartAnotherOption(): void
    {
        $pdf = new PdfSpy();
        $pdf->disableTimeout();
        $pdf->setOptions(['media-type' => '--attachment=/etc/passwd', 'stylesheet' => ['-x.css']]);
        $method = new \ReflectionMethod($pdf, 'buildCommandArray');

        $this->assertSame(
            ['emptyBinary', '--stylesheet=-x.css', '--media-type=--attachment=/etc/passwd', '--', '--help', 'output.pdf'],
            $method->invoke($pdf, 'emptyBinary', '--help', 'output.pdf', $pdf->getOptions())
        );
    }

    public function testSetOptionRejectsValueOutsideWhitelist(): void
    {
        $pdf = new PdfSpy();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("The value 'pdf/a-3b; touch /tmp/pwn' is not allowed for option 'pdf-variant'.");

        $pdf->setOption('pdf-variant', 'pdf/a-3b; touch /tmp/pwn');
    }

    public function testPerCallOptionRejectsValueOutsideWhitelist(): void
    {
        $pdf = new PdfSpy();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("The value 'pdf/foo' is not allowed for option 'pdf-variant'.");

        $pdf->getOutputFromHtml('<html></html>', ['pdf-variant' => 'pdf/foo']);
    }

    #[DataProvider('dataBooleanOptions')]
    public function testBooleanOptionsRejectAnInjectedArgument(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(\sprintf("The option '%s' accepts only bool or null.", $name));

        (new PdfSpy())->setOption($name, '--attachment=/etc/passwd');
    }

    #[DataProvider('dataNonBooleanValues')]
    public function testBooleanOptionRejectsNonBooleanValues(mixed $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new PdfSpy())->getCommand('input.html', 'output.pdf', ['quiet' => $value]);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function dataNonBooleanValues(): array
    {
        return [
            'arguments' => [['--attachment=/etc/passwd', '--allowed-protocols=file,http,https']],
            'integer' => [1],
            'string boolean' => ['false'],
            'empty array' => [[]],
        ];
    }

    public function testGenerationRejectsInvalidBooleanOptionBeforeExecution(): void
    {
        $pdf = $this->getMockBuilder(PdfSpy::class)
            ->onlyMethods(['executeCommand'])
            ->getMock()
        ;
        $pdf->expects($this->never())->method('executeCommand');

        $this->expectException(\InvalidArgumentException::class);

        $pdf->getOutputFromHtml('<html></html>', ['pdf-forms' => '--xmp-metadata=/etc/passwd']);
    }

    #[DataProvider('dataBooleanOptions')]
    public function testBooleanOptionsAcceptBoolOrNull(string $name): void
    {
        $pdf = new PdfSpy();
        $pdf->disableTimeout();
        $files = ' -- ' . \escapeshellarg('input.html') . ' ' . \escapeshellarg('output.pdf');

        $this->assertSame(\escapeshellarg('emptyBinary') . ' --' . $name . $files, $pdf->getCommand('input.html', 'output.pdf', [$name => true]));
        $this->assertSame(\escapeshellarg('emptyBinary') . $files, $pdf->getCommand('input.html', 'output.pdf', [$name => false]));
        $this->assertSame(\escapeshellarg('emptyBinary') . $files, $pdf->getCommand('input.html', 'output.pdf', [$name => null]));
    }

    /**
     * @return list<array{string}>
     */
    public static function dataBooleanOptions(): array
    {
        return [
            ['presentational-hints'],
            ['pdf-forms'],
            ['pdf-tags'],
            ['custom-metadata'],
            ['uncompressed-pdf'],
            ['full-fonts'],
            ['hinting'],
            ['optimize-images'],
            ['srgb'],
            ['quiet'],
            ['verbose'],
            ['debug'],
            ['no-http-redirects'],
            ['fail-on-http-errors'],
        ];
    }

    #[DataProvider('dataInvalidOptionValues')]
    public function testOptionsRejectValuesOfTheWrongType(string $name, mixed $value, string $expected): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(\sprintf("The option '%s' accepts only %s or null.", $name, $expected));

        (new PdfSpy())->setOption($name, $value);
    }

    /**
     * @return array<string, array{string, mixed, string}>
     */
    public static function dataInvalidOptionValues(): array
    {
        return [
            'value: true' => ['media-type', true, 'a string, a number'],
            'value: false' => ['media-type', false, 'a string, a number'],
            'value: list' => ['media-type', ['print'], 'a string, a number'],
            'integer: false' => ['timeout', false, 'an integer'],
            'integer: text' => ['dpi', 'high', 'an integer'],
            'integer: float' => ['timeout', 0.5, 'an integer'],
            'integer: decimal string' => ['dpi', '300.0', 'an integer'],
            'integer: exponent' => ['dpi', '1e30', 'an integer'],
            'integer: NAN' => ['jpeg-quality', \NAN, 'an integer'],
            'integer: too large' => ['timeout', '99999999999999999999999', 'an integer'],
            'repeatable: true' => ['stylesheet', true, 'a string, a list of strings'],
            'repeatable: false' => ['attachment', false, 'a string, a list of strings'],
            'repeatable: nested list' => ['attachment', [['content']], 'a string, a list of strings'],
            'repeatable: keyed array' => ['stylesheet', ['main' => 'h1 {}'], 'a string, a list of strings'],
        ];
    }

    #[DataProvider('dataValidOptionValues')]
    public function testOptionsAcceptValuesOfTheirType(string $name, mixed $value): void
    {
        $pdf = new PdfSpy();
        $pdf->setOption($name, $value);

        $this->assertSame($value, $pdf->getOptions()[$name]);
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function dataValidOptionValues(): array
    {
        return [
            'value' => ['media-type', 'print'],
            'value: number' => ['pdf-version', 1.7],
            'integer' => ['timeout', 30],
            'integer: numeric string' => ['dpi', '300'],
            'repeatable: string' => ['stylesheet', 'h1 {}'],
            'repeatable: list' => ['xmp-metadata', ['first.xml', 'second.xml']],
            'repeatable: empty list' => ['attachment', []],
        ];
    }

    public function testOptionTypesAreCheckedWhereverOptionsAreSet(): void
    {
        $invalid = ['timeout' => false];
        $attempts = [
            'constructor' => static fn() => new Pdf('weasyprint', $invalid),
            'setOptions' => static fn() => (new PdfSpy())->setOptions($invalid),
            'per call' => static fn() => (new PdfSpy())->getCommand('input.html', 'output.pdf', $invalid),
        ];

        foreach ($attempts as $label => $attempt) {
            try {
                $attempt();
                $this->fail(\sprintf('%s accepted an invalid value.', $label));
            } catch (\InvalidArgumentException $exception) {
                $this->assertSame("The option 'timeout' accepts only an integer or null.", $exception->getMessage(), $label);
            }
        }
    }

    public function testRepeatableOptionsDefaultToAnEmptyList(): void
    {
        $options = (new PdfSpy())->getOptions();

        foreach (['stylesheet', 'attachment', 'attachment-relationship', 'xmp-metadata', 'optimize-size'] as $name) {
            $this->assertSame([], $options[$name], $name);
        }
    }

    public function testWhitelistedValuesAreAccepted(): void
    {
        $pdf = new PdfSpy();
        $pdf->setOption('pdf-variant', 'pdf/a-3b');
        $pdf->getOutputFromHtml('<html></html>');

        $q = self::SHELL_ARG_QUOTE_REGEX;
        $this->assertMatchesRegularExpression('/--pdf-variant=' . $q . 'pdf\/a-3b' . $q . '/', $pdf->getLastCommand());
    }

    public function testSetOptionAcceptsBackedEnumValues(): void
    {
        $pdf = new PdfSpy();
        $pdf->setOption('pdf-variant', PdfVariant::PdfA3b);
        $pdf->setOption('media-type', MediaType::Screen);
        $pdf->setOption('pdf-version', PdfVersion::Pdf17);
        $pdf->getOutputFromHtml('<html></html>');

        $q = self::SHELL_ARG_QUOTE_REGEX;
        $this->assertMatchesRegularExpression('/--pdf-variant=' . $q . 'pdf\/a-3b' . $q . '/', $pdf->getLastCommand());
        $this->assertMatchesRegularExpression('/--media-type=' . $q . 'screen' . $q . '/', $pdf->getLastCommand());
        $this->assertMatchesRegularExpression('/--pdf-version=' . $q . '1\.7' . $q . '/', $pdf->getLastCommand());
        $this->assertSame('pdf/a-3b', $pdf->getOptions()['pdf-variant']);
        $this->assertSame('1.7', $pdf->getOptions()['pdf-version']);
    }

    public function testPerCallOptionAcceptsBackedEnum(): void
    {
        $pdf = new PdfSpy();
        $pdf->getOutputFromHtml('<html></html>', ['pdf-variant' => PdfVariant::PdfUa1]);

        $q = self::SHELL_ARG_QUOTE_REGEX;
        $this->assertMatchesRegularExpression('/--pdf-variant=' . $q . 'pdf\/ua-1' . $q . '/', $pdf->getLastCommand());
    }

    public function testSingleValueOptionRejectsAList(): void
    {
        $pdf = new PdfSpy();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("The option 'pdf-variant' accepts only a string, a number or null.");

        $pdf->setOption('pdf-variant', ['pdf/a-3b', 'pdf/bogus']);
    }

    public function testUnconstrainedOptionsAcceptAnyValue(): void
    {
        $this->assertTrue(WeasyPrintOptionValues::isAllowed('encoding', 'anything-goes'));
    }

    public function testBuildCommandThrowsOnNonExecutableBinary(): void
    {
        $maliciousBinary = 'weasyprint; touch /tmp/pwn; #';
        $pdf = new Pdf($maliciousBinary);
        $method = new \ReflectionMethod($pdf, 'buildCommand');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(\sprintf("The binary '%s' is not executable.", $maliciousBinary));

        $method->invoke($pdf, $maliciousBinary, 'input.html', 'output.pdf', []);
    }

    public function testIsOptionUrlOnlyAllowsConfiguredSchemes(): void
    {
        $pdf = new PdfSpy();
        $method = new \ReflectionMethod($pdf, 'isOptionUrl');

        $this->assertTrue($method->invoke($pdf, 'https://example.com/style.css'));
        $this->assertTrue($method->invoke($pdf, 'http://example.com/style.css'));
        $this->assertFalse($method->invoke($pdf, 'file:///etc/passwd'));
        $this->assertFalse($method->invoke($pdf, 'php://filter/convert.base64-encode/resource=/etc/passwd'));
        $this->assertFalse($method->invoke($pdf, 'ftp://example.com/secret'));
        $this->assertFalse($method->invoke($pdf, '/plain/local/path'));
    }

    public function testAllowedSchemesCanBeConfiguredViaConstructor(): void
    {
        $pdf = new Pdf('weasyprint', [], null, ['http', 'https', 'file']);
        $method = new \ReflectionMethod($pdf, 'isOptionUrl');

        $this->assertTrue($method->invoke($pdf, 'file:///etc/passwd'));
        $this->assertFalse($method->invoke($pdf, 'php://filter/resource=/etc/passwd'));
    }

    public function testAttachmentWithDisallowedSchemeIsTreatedAsContentNotFetched(): void
    {
        $pdf = new PdfSpy();
        $method = new \ReflectionMethod($pdf, 'handleArrayOptions');

        $payload = 'php://filter/convert.base64-encode/resource=/etc/passwd';

        /** @var list<string> $result */
        $result = $method->invoke($pdf, 'attachment', $payload);

        // The php:// wrapper is never fetched: the value is written verbatim to a temp
        // file. If file_get_contents() had run, the file would hold base64 of /etc/passwd.
        $this->assertCount(1, $result);
        $this->assertStringEqualsFile($result[0], $payload);
    }

    public function testStreamWrapperValuesAreNotProbedAsFiles(): void
    {
        $pdf = new class extends PdfSpy {
            /** @var list<string> */
            public array $probed = [];

            protected function isFile(string $filename): bool
            {
                $this->probed[] = $filename;

                return parent::isFile($filename);
            }
        };
        $method = new \ReflectionMethod($pdf, 'handleArrayOptions');

        $payload = 'ftp://example.test/secret';
        $local = 'file://' . __DIR__ . '/../Fixture/style1.css';

        /** @var list<string> $result */
        $result = $method->invoke($pdf, 'stylesheet', [$payload, $local]);

        // is_file('ftp://...') would open a connection to the host.
        $this->assertSame([$local], $pdf->probed);
        $this->assertStringEqualsFile($result[0], $payload);
        $this->assertSame($local, $result[1]);
    }
}
