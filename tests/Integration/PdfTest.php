<?php

namespace Pontedilana\PhpWeasyPrint\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Pontedilana\PhpWeasyPrint\Enum\PdfVariant;
use Pontedilana\PhpWeasyPrint\Pdf;
use Symfony\Component\Process\Process;

#[CoversClass(\Pontedilana\PhpWeasyPrint\AbstractGenerator::class)]
#[CoversClass(Pdf::class)]
class PdfTest extends TestCase
{
    private Pdf $pdf;
    private string $binary;

    protected function setUp(): void
    {
        $binary = \getenv('WEASYPRINT_BINARY');
        $this->assertNotFalse($binary, 'Set WEASYPRINT_BINARY to the executable path.');
        $this->binary = $binary;
        $this->pdf = new Pdf($binary);
        $this->pdf->setTimeout(30);
    }

    protected function tearDown(): void
    {
        if (isset($this->pdf)) {
            $this->pdf->removeTemporaryFiles();
        }
    }

    public function testVersionAndInfoComeFromTheBinary(): void
    {
        // Read the raw output independently, so getVersion() is not checked against itself.
        $process = new Process([$this->binary, '--version']);
        $process->mustRun();

        $this->assertSame('WeasyPrint version ' . $this->pdf->getVersion(), \trim($process->getOutput()));
        $this->assertStringContainsString('Pango version', $this->pdf->getInfo());
    }

    public function testGenerateWithEnumsNumericOptionsAndAttachments(): void
    {
        $output = $this->pdf->getOutputFromHtml('<!doctype html><h1>Qualità PDF</h1>', [
            'pdf-variant' => PdfVariant::PdfA3b,
            'dpi' => '300.0',
            'jpeg-quality' => '85.9',
            'timeout' => '30.0',
            'stylesheet' => 'h1 { color: navy; }',
            'attachment' => __DIR__ . '/../Fixture/attachment-one.txt',
        ]);

        $this->assertStringStartsWith('%PDF-', $output);
        $this->assertStringContainsString('%%EOF', $output);
    }

    public function testOverwriteReplacesAnExistingDocument(): void
    {
        $output = \tempnam(\sys_get_temp_dir(), 'weasyprint-existing-');
        $this->assertNotFalse($output);
        \file_put_contents($output, 'original');
        try {
            $this->pdf->generateFromHtml('<!doctype html><p>Replacement</p>', 'file://' . $output, [], true);
            $contents = \file_get_contents($output);
            $this->assertNotFalse($contents);
            $this->assertStringStartsWith('%PDF-', $contents);
            $this->assertStringContainsString('%%EOF', $contents);
        } finally {
            \unlink($output);
        }
    }

    public function testGenerateWithVersionSpecificOptions(): void
    {
        $options = \version_compare($this->pdf->getVersion(), '69.0', '>=')
            ? ['output-intent' => 'srgb']
            : ['optimize-size' => ['fonts', 'images']];
        $output = $this->pdf->getOutputFromHtml('<!doctype html><p>Version-specific options</p>', $options);

        $this->assertStringStartsWith('%PDF-', $output);
        $this->assertStringContainsString('%%EOF', $output);
    }
}
