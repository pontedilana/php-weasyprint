<?php

namespace Pontedilana\PhpWeasyPrint\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pontedilana\PhpWeasyPrint\Pdf;
use Pontedilana\PhpWeasyPrint\Tests\PdfSpy;

/**
 * @covers \Pontedilana\PhpWeasyPrint\Pdf
 */
class PdfTest extends TestCase
{
    public const SHELL_ARG_QUOTE_REGEX = '(?:"|\')'; // escapeshellarg produces double quotes on Windows, single quotes otherwise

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

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::__construct
     */
    public function testCreateInstance(): void
    {
        $testObject = new Pdf();
        /** @phpstan-ignore-next-line */
        $this->assertInstanceOf(Pdf::class, $testObject);
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::setTemporaryFolder
     */
    public function testThatSomethingUsingTmpFolder(): void
    {
        $q = self::SHELL_ARG_QUOTE_REGEX;
        $testObject = new PdfSpy();
        $testObject->setTemporaryFolder(__DIR__);

        $testObject->getOutputFromHtml('<html></html>', ['stylesheet' => 'html {font-size: 16px;}']);
        $this->assertMatchesRegularExpression('/' . $q . 'emptyBinary' . $q . ' --stylesheet ' . $q . '.*' . $q . ' --timeout \d* ' . $q . '.*' . $q . ' ' . $q . '.*' . $q . '/', $testObject->getLastCommand());
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::setTemporaryFolder
     */
    public function testThatSomethingUsingNonexistentTmpFolder(): void
    {
        $temporaryFolder = \sys_get_temp_dir() . '/i-dont-exist';

        $testObject = new PdfSpy();
        $testObject->setTemporaryFolder($temporaryFolder);

        $testObject->getOutputFromHtml('<html></html>', ['stylesheet' => 'html {font-size: 16px;}']);

        $this->assertDirectoryExists($temporaryFolder);
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::createTemporaryFile
     */
    public function testRemovesLocalFilesOnError(): void
    {
        $pdf = new PdfSpy();
        $method = new \ReflectionMethod($pdf, 'createTemporaryFile');
        (\PHP_VERSION_ID < 80100) && $method->setAccessible(true);
        $method->invoke($pdf, 'test', $pdf->getDefaultExtension());
        $this->assertCount(1, $pdf->temporaryFiles);
        $this->expectException(\RuntimeException::class);
        throw new \RuntimeException('Throw exception to cleanup files');
        /** @phpstan-ignore-next-line */
        $this->assertFileDoesNotExist(\reset($pdf->temporaryFiles));
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::__construct
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::__destruct
     */
    public function testShutdownHandlerDoesNotKeepTheInstanceAlive(): void
    {
        $pdf = new PdfSpy();
        $method = new \ReflectionMethod($pdf, 'createTemporaryFile');
        (\PHP_VERSION_ID < 80100) && $method->setAccessible(true);
        $file = $method->invoke($pdf, 'test', $pdf->getDefaultExtension());
        $reference = \WeakReference::create($pdf);
        unset($pdf);

        $this->assertNull($reference->get());
        $this->assertFileDoesNotExist($file);
    }

    /**
     * @dataProvider dataOptions
     */
    public function testOptions(array $options, string $expectedRegex): void
    {
        $testObject = new PdfSpy();
        $testObject->getOutputFromHtml('<html></html>', $options);
        // fwrite(\STDERR, print_r($testObject->getLastCommand() . "\n\n", true));
        $this->assertMatchesRegularExpression($expectedRegex, $testObject->getLastCommand());
    }

    public function dataOptions(): array
    {
        $q = self::SHELL_ARG_QUOTE_REGEX;

        return [
            '0 - no options' => [
                [],
                '/' . $q . 'emptyBinary' . $q . ' --timeout \d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '1 - pass a single stylesheet URL' => [
                ['stylesheet' => 'https://google.com'],
                '/' . $q . 'emptyBinary' . $q . ' --stylesheet ' . $q . 'https:\/\/google\.com' . $q . ' --timeout \d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '2 - pass a single stylesheet file' => [
                ['stylesheet' => __DIR__ . '/../Fixture/style1.css'],
                '/' . $q . 'emptyBinary' . $q . ' --stylesheet ' . $q . \preg_quote(__DIR__ . '/../Fixture/style1.css', '/') . $q . ' --timeout \d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '3 - pass two stylesheet files' => [
                ['stylesheet' => [__DIR__ . '/../Fixture/style1.css', __DIR__ . '/../Fixture/style2.css']],
                '/' . $q . 'emptyBinary' . $q . ' --stylesheet ' . $q . \preg_quote(__DIR__ . '/../Fixture/style1.css', '/') . $q . ' '
                . '--stylesheet ' . $q . \preg_quote(__DIR__ . '/../Fixture/style2.css', '/') . $q . ' --timeout \d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '4 - pass one stylesheet file and one inline css' => [
                ['stylesheet' => [__DIR__ . '/../Fixture/style1.css', 'html {font-size: 24px;}']],
                '/' . $q . 'emptyBinary' . $q . ' --stylesheet ' . $q . \preg_quote(__DIR__ . '/../Fixture/style1.css', '/') . $q . ' '
                . '--stylesheet ' . $q . '.*php_weasyprint.*\.css' . $q . ' --timeout \d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '5 - save the given stylesheet CSS string into a temporary file and pass that filename' => [
                ['stylesheet' => 'html {font-size: 16px;}'],
                '/' . $q . 'emptyBinary' . $q . ' --stylesheet ' . $q . '.*\.css' . $q . ' --timeout \d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '6 - pass an attachment URL to WeasyPrint' => [
                ['attachment' => 'https://example.test/attachment.txt'],
                '/' . $q . 'emptyBinary' . $q . ' --attachment ' . $q . 'https:\/\/example\.test\/attachment\.txt' . $q . ' --timeout \d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '7 - pass multiple attachment URLs to WeasyPrint' => [
                ['attachment' => ['https://example.test/one.txt', 'HTTP://example.test/two.txt']],
                '/' . $q . 'emptyBinary' . $q . ' --attachment ' . $q . 'https:\/\/example\.test\/one\.txt' . $q . ' --attachment ' . $q . 'HTTP:\/\/example\.test\/two\.txt' . $q . ' --timeout \d* ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],

            '8 - set integer, string, and boolean options' => [
                ['pdf-variant' => 'pdf/ua-1', 'dpi' => 300, 'timeout' => 60, 'srgb' => true, 'resolution' => 100],
                '/' . $q . 'emptyBinary' . $q . " --pdf-variant 'pdf\/ua-1' --dpi 300 --timeout 60 --srgb --resolution 100 " . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],
            '9 - new boolean options' => [
                ['no-http-redirects' => true, 'fail-on-http-errors' => true, 'verbose' => true, 'debug' => true, 'info' => true, 'version' => true],
                '/' . $q . 'emptyBinary' . $q . ' --timeout \d* --info --verbose --debug --version --no-http-redirects --fail-on-http-errors ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],
            '10 - output intent option' => [
                ['output-intent' => 'device-cmyk'],
                '/' . $q . 'emptyBinary' . $q . ' --timeout \d* --output-intent ' . $q . 'device-cmyk' . $q . ' ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],
        ];
    }

    public function testSetTimeoutConfiguresBothProcessAndWeasyPrintTimeout(): void
    {
        $testObject = new PdfSpy();
        $testObject->setTimeout(30);
        $testObject->getOutputFromHtml('<html></html>');

        // Verify that --timeout 30 is in the command
        $this->assertMatchesRegularExpression('/--timeout 30/', $testObject->getLastCommand());
    }

    /**
     * @dataProvider dataBooleanOptions
     */
    public function testBooleanOptionsRejectAnInjectedArgument(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(\sprintf("The option '%s' accepts only bool or null.", $name));

        (new PdfSpy())->getCommand('input.html', 'output.pdf', [$name => '--attachment=/etc/passwd']);
    }

    /**
     * @dataProvider dataNonBooleanValues
     *
     * @param mixed $value
     */
    public function testBooleanOptionRejectsNonBooleanValues($value): void
    {
        $pdf = new PdfSpy();
        $pdf->setOption('quiet', $value);

        $this->expectException(\InvalidArgumentException::class);

        $pdf->getCommand('input.html', 'output.pdf');
    }

    public function dataNonBooleanValues(): array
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

    /**
     * @dataProvider dataBooleanOptions
     */
    public function testBooleanOptionsAcceptBoolOrNull(string $name): void
    {
        $pdf = new PdfSpy();
        $pdf->disableTimeout();
        $files = ' ' . \escapeshellarg('input.html') . ' ' . \escapeshellarg('output.pdf');

        $this->assertSame(\escapeshellarg('emptyBinary') . ' --' . $name . $files, $pdf->getCommand('input.html', 'output.pdf', [$name => true]));
        $this->assertSame(\escapeshellarg('emptyBinary') . $files, $pdf->getCommand('input.html', 'output.pdf', [$name => false]));
        $this->assertSame(\escapeshellarg('emptyBinary') . $files, $pdf->getCommand('input.html', 'output.pdf', [$name => null]));
    }

    public function dataBooleanOptions(): array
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
            ['info'],
            ['quiet'],
            ['verbose'],
            ['debug'],
            ['version'],
            ['no-http-redirects'],
            ['fail-on-http-errors'],
        ];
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

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::createTemporaryFile
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::__destruct
     */
    public function testRemovesLocalFilesOnDestruct(): void
    {
        $pdf = new PdfSpy();
        $method = new \ReflectionMethod($pdf, 'createTemporaryFile');
        (\PHP_VERSION_ID < 80100) && $method->setAccessible(true);
        $method->invoke($pdf, 'test', $pdf->getDefaultExtension());
        $this->assertCount(1, $pdf->temporaryFiles);
        $file = \reset($pdf->temporaryFiles);
        $this->assertIsNotBool($file);
        $this->assertFileExists($file);
        $pdf->__destruct();
        $this->assertFileDoesNotExist($file);
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::createTemporaryFile
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::getTemporaryFiles
     */
    public function testTemporaryFilesAreOwnerOnly(): void
    {
        if ('Windows' === \PHP_OS_FAMILY) {
            $this->markTestSkipped('POSIX permissions only.');
        }

        $pdf = new PdfSpy();
        $method = new \ReflectionMethod($pdf, 'createTemporaryFile');
        (\PHP_VERSION_ID < 80100) && $method->setAccessible(true);
        /** @var string $file */
        $file = $method->invoke($pdf, '<html></html>', 'html');

        $this->assertSame([$file], $pdf->getTemporaryFiles());
        $this->assertSame(0600, \fileperms($file) & 0777);
        $this->assertStringEqualsFile($file, '<html></html>');
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::getOutput
     */
    public function testGetOutputFileIsOwnerOnly(): void
    {
        if ('Windows' === \PHP_OS_FAMILY) {
            $this->markTestSkipped('POSIX permissions only.');
        }

        $pdf = $this->createFakeWeasyPrint();
        $umask = \umask();

        $this->assertSame('%PDF', $pdf->getOutputFromHtml('<html></html>'));
        $this->assertSame(0600, $pdf->outputPermissions);
        $this->assertSame($umask, \umask());
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::generate
     */
    public function testOverwriteKeepsTheOutputFilePermissions(): void
    {
        if ('Windows' === \PHP_OS_FAMILY) {
            $this->markTestSkipped('POSIX permissions only.');
        }

        $output = \sys_get_temp_dir() . \DIRECTORY_SEPARATOR . \uniqid('php_weasyprint_test', true) . '.pdf';
        \file_put_contents($output, 'old');
        \chmod($output, 0640);
        $pdf = $this->createFakeWeasyPrint();
        $umask = \umask();

        try {
            $pdf->generateFromHtml('<html></html>', $output, [], true);

            $this->assertStringEqualsFile($output, '%PDF');
            $this->assertSame(0640, $pdf->outputPermissions);
            $this->assertSame(0640, \fileperms($output) & 0777);
            $this->assertSame(0700, $pdf->directoryOwnerPermissions);
            $this->assertSame($umask, \umask());
        } finally {
            @\unlink($output);
        }
    }

    /**
     * A Pdf whose "WeasyPrint" writes the output file like the real binary: created anew, with the inherited umask.
     *
     * @return Pdf&object{outputPermissions: int|null, directoryOwnerPermissions: int|null}
     */
    private function createFakeWeasyPrint(): Pdf
    {
        return new class('emptyBinary') extends Pdf {
            public ?int $outputPermissions = null;
            public ?int $directoryOwnerPermissions = null;
            private string $output = '';

            protected function getEscapedBinary(string $binary): string
            {
                return \escapeshellarg($binary);
            }

            protected function buildCommand(string $binary, string $input, string $output, array $options = []): string
            {
                $this->output = $output;

                return parent::buildCommand($binary, $input, $output, $options);
            }

            protected function executeCommand(string $command): array
            {
                \file_put_contents($this->output, '%PDF');
                $this->outputPermissions = \fileperms($this->output) & 0777;
                // WeasyPrint may also create directories, e.g. a font cache, under the same umask.
                $directory = $this->output . '.dir';
                \mkdir($directory);
                $this->directoryOwnerPermissions = \fileperms($directory) & 0700;
                \rmdir($directory);

                return [0, '', ''];
            }
        };
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::buildCommand
     */
    public function testBuildCommandHandlesIntegerOptions(): void
    {
        $pdf = new PdfSpy();
        $method = new \ReflectionMethod($pdf, 'buildCommand');
        (\PHP_VERSION_ID < 80100) && $method->setAccessible(true);

        $command = $method->invoke($pdf, \PHP_BINARY, 'input.html', 'output.pdf', [
            'dpi' => 300,
            'jpeg-quality' => 85,
            'timeout' => 60,
            'resolution' => 100,
        ]);

        $this->assertStringContainsString('--dpi 300', $command);
        $this->assertStringContainsString('--jpeg-quality 85', $command);
        $this->assertStringContainsString('--timeout 60', $command);
        $this->assertStringContainsString('--resolution 100', $command);
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::buildCommand
     */
    public function testBuildCommandHandlesDeprecatedFormatOption(): void
    {
        $pdf = new PdfSpy();
        $method = new \ReflectionMethod($pdf, 'buildCommand');
        (\PHP_VERSION_ID < 80100) && $method->setAccessible(true);

        $command = $method->invoke($pdf, \PHP_BINARY, 'input.html', 'output.pdf', [
            'format' => 'pdf',
        ]);

        // The deprecated format option is escaped like every other string option
        $this->assertStringContainsString("--format 'pdf'", $command);
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::buildCommand
     */
    public function testBuildCommandEscapesShellMetacharactersInFormatOption(): void
    {
        $pdf = new PdfSpy();
        $method = new \ReflectionMethod($pdf, 'buildCommand');
        (\PHP_VERSION_ID < 80100) && $method->setAccessible(true);

        $command = $method->invoke($pdf, \PHP_BINARY, 'input.html', 'output.pdf', [
            'format' => 'pdf; touch /tmp/pwn; #',
        ]);

        $this->assertStringContainsString("--format 'pdf; touch /tmp/pwn; #'", $command);
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::buildCommand
     */
    public function testBuildCommandThrowsOnNonExecutableBinary(): void
    {
        $maliciousBinary = 'weasyprint; touch /tmp/pwn; #';
        $pdf = new Pdf($maliciousBinary);
        $method = new \ReflectionMethod($pdf, 'buildCommand');
        (\PHP_VERSION_ID < 80100) && $method->setAccessible(true);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(\sprintf("The binary '%s' is not executable.", $maliciousBinary));

        $method->invoke($pdf, $maliciousBinary, 'input.html', 'output.pdf', []);
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::isOptionUrl
     */
    public function testIsOptionUrlOnlyAllowsConfiguredSchemes(): void
    {
        $pdf = new PdfSpy();
        $method = new \ReflectionMethod($pdf, 'isOptionUrl');
        (\PHP_VERSION_ID < 80100) && $method->setAccessible(true);

        $this->assertTrue($method->invoke($pdf, 'https://example.com/style.css'));
        $this->assertTrue($method->invoke($pdf, 'http://example.com/style.css'));
        $this->assertFalse($method->invoke($pdf, 'file:///etc/passwd'));
        $this->assertFalse($method->invoke($pdf, 'php://filter/convert.base64-encode/resource=/etc/passwd'));
        $this->assertFalse($method->invoke($pdf, 'ftp://example.com/secret'));
        $this->assertFalse($method->invoke($pdf, '/plain/local/path'));
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::__construct
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::isOptionUrl
     */
    public function testAllowedSchemesCanBeConfiguredViaConstructor(): void
    {
        $pdf = new Pdf('weasyprint', [], null, ['http', 'https', 'file']);
        $method = new \ReflectionMethod($pdf, 'isOptionUrl');
        (\PHP_VERSION_ID < 80100) && $method->setAccessible(true);

        $this->assertTrue($method->invoke($pdf, 'file:///etc/passwd'));
        $this->assertFalse($method->invoke($pdf, 'php://filter/resource=/etc/passwd'));
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::handleArrayOptions
     */
    public function testAttachmentWithDisallowedSchemeIsTreatedAsContentNotFetched(): void
    {
        $pdf = new PdfSpy();
        $method = new \ReflectionMethod($pdf, 'handleArrayOptions');
        (\PHP_VERSION_ID < 80100) && $method->setAccessible(true);

        $payload = 'php://filter/convert.base64-encode/resource=/etc/passwd';

        /** @var list<string> $result */
        $result = $method->invoke($pdf, 'attachment', $payload);

        // The php:// wrapper is never fetched: the value is written verbatim to a temp
        // file. If file_get_contents() had run, the file would hold base64 of /etc/passwd.
        $this->assertCount(1, $result);
        $this->assertStringEqualsFile($result[0], $payload);
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::setOption
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::generate
     */
    public function testOptionsRemovedIn30TriggerADeprecationWhenEnabled(): void
    {
        $deprecations = [];
        \set_error_handler(static function(int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            $pdf = new PdfSpy();
            $pdf->setOption('format', null);
            $pdf->setOption('version', false);
            $pdf->setOption('resolution', 100);
            $pdf->getOutputFromHtml('<html></html>', ['info' => true]);
        } finally {
            \restore_error_handler();
        }

        // Each call triggers once: the per-call options are not checked again after the merge.
        $this->assertSame([
            'Since pontedilana/php-weasyprint 2.9: the "resolution" option is deprecated and will be removed in 3.0, WeasyPrint 53+ only generates PDF, remove it.',
            'Since pontedilana/php-weasyprint 2.9: the "info" option is deprecated and will be removed in 3.0, use Pdf::getInfo() instead.',
        ], $deprecations);
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::setOption
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::generate
     */
    public function testOptionValuesRejectedIn30TriggerADeprecation(): void
    {
        $deprecations = [];
        \set_error_handler(static function(int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            $pdf = new PdfSpy();
            $pdf->setOption('timeout', false);
            $pdf->setOption('dpi', '300.0');
            $pdf->setOption('stylesheet', ['main' => 'h1 {}']);
            $pdf->getOutputFromHtml('<html></html>', ['media-type' => false]);
            // Values 3.0 accepts.
            $pdf->setOptions(['timeout' => '30', 'jpeg-quality' => 85, 'stylesheet' => [], 'attachment' => 'content', 'pdf-version' => '1.7', 'media-type' => null, 'quiet' => true]);
        } finally {
            \restore_error_handler();
        }

        $this->assertSame([
            'Since pontedilana/php-weasyprint 2.10: passing false to the "timeout" option is deprecated, 3.0 accepts only an integer or null (use null to turn the option off).',
            'Since pontedilana/php-weasyprint 2.10: passing \'300.0\' to the "dpi" option is deprecated, 3.0 accepts only an integer or null.',
            'Since pontedilana/php-weasyprint 2.10: passing array to the "stylesheet" option is deprecated, 3.0 accepts only a string, a list of strings or null.',
            'Since pontedilana/php-weasyprint 2.10: passing false to the "media-type" option is deprecated, 3.0 accepts only a string, a number or null (use null to turn the option off).',
        ], $deprecations);
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::getVersion
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::getInfo
     */
    public function testVersionAndInfoReturnTheBinaryOutput(): void
    {
        $pdf = new class(\PHP_BINARY) extends Pdf {
            /** @var list<string> */
            public array $commands = [];

            protected function executeCommand(string $command): array
            {
                $this->commands[] = $command;

                return [0, "WeasyPrint version 70.0\n", ''];
            }
        };

        $this->assertSame('70.0', $pdf->getVersion());
        $this->assertSame('WeasyPrint version 70.0', $pdf->getInfo());
        $this->assertSame([\escapeshellarg(\PHP_BINARY) . ' --version', \escapeshellarg(\PHP_BINARY) . ' --info'], $pdf->commands);
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::getVersion
     */
    public function testVersionFailsWhenTheOutputHoldsNoVersionNumber(): void
    {
        $pdf = new class(\PHP_BINARY) extends Pdf {
            protected function executeCommand(string $command): array
            {
                return [0, 'not a version', ''];
            }
        };

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Could not read the WeasyPrint version from 'not a version'.");
        $pdf->getVersion();
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::getVersion
     */
    public function testVersionFailsWhenTheProcessFails(): void
    {
        $pdf = new class(\PHP_BINARY) extends Pdf {
            protected function executeCommand(string $command): array
            {
                return [1, '', 'boom'];
            }
        };

        $this->expectException(\RuntimeException::class);
        $pdf->getVersion();
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::handleArrayOptions
     */
    public function testStreamWrapperOptionValuesAreNotProbed(): void
    {
        $pdf = new class('emptyBinary') extends Pdf {
            /** @var list<string> */
            public array $probed = [];

            protected function isFile(string $filename): bool
            {
                $this->probed[] = $filename;

                return parent::isFile($filename);
            }
        };
        $method = new \ReflectionMethod($pdf, 'handleArrayOptions');
        (\PHP_VERSION_ID < 80100) && $method->setAccessible(true);
        $stylesheet = __DIR__ . '/../Fixture/style1.css';

        $values = [
            'ftp://example.com/style.css',
            'PHAR://archive.phar/style.css',
            'File://' . $stylesheet,
            '\\\\example.test\\share\\style.css',
            '//example.test/share/style.css',
        ];

        /** @var list<string> $result */
        $result = $method->invoke($pdf, 'attachment', \array_merge($values, [$stylesheet]));

        // is_file() would connect to the host of a wrapper or UNC path (on Windows, over
        // SMB), and a file:// URL passed through would let WeasyPrint attach any local file.
        $this->assertSame([$stylesheet], $pdf->probed);
        foreach ($values as $i => $value) {
            $this->assertStringEqualsFile($result[$i], $value);
        }
        $this->assertSame($stylesheet, $result[5]);
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\Pdf::handleArrayOptions
     */
    public function testFileUrlsArePassedThroughOnlyWhenAllowed(): void
    {
        $local = 'file://' . \realpath(__DIR__ . '/../Fixture/style1.css');
        $pdf = new Pdf('emptyBinary', [], null, ['https', 'file']);
        $method = new \ReflectionMethod($pdf, 'handleArrayOptions');
        (\PHP_VERSION_ID < 80100) && $method->setAccessible(true);

        $this->assertSame([$local], $method->invoke($pdf, 'attachment', $local));
    }

    /**
     * @covers \Pontedilana\PhpWeasyPrint\AbstractGenerator::prepareOutput
     */
    public function testGenerationRejectsADanglingLinkAsOutput(): void
    {
        $directory = \sys_get_temp_dir() . '/php_weasyprint_link_' . \bin2hex(\random_bytes(4));
        \mkdir($directory);
        $output = $directory . '/link.pdf';
        $target = $directory . '/target.pdf';
        \symlink($target, $output);

        try {
            (new PdfSpy())->generateFromHtml('<h1>Test</h1>', $output, [], true);
            $this->fail('A dangling link must be rejected.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('it is a link', $exception->getMessage());
        } finally {
            \unlink($output);
            \rmdir($directory);
        }
        $this->assertFileDoesNotExist($target);
    }
}
