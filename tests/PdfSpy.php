<?php

namespace Pontedilana\PhpWeasyPrint\Tests;

use Pontedilana\PhpWeasyPrint\Pdf;

class PdfSpy extends Pdf
{
    private string $lastCommand;

    public function __construct()
    {
        parent::__construct('emptyBinary');
    }

    public function getLastCommand(): string
    {
        return $this->lastCommand;
    }

    protected function checkBinary(string $binary): void
    {
        // 'emptyBinary' is a stub, not a real file: skip the executable check in the spy.
    }

    /**
     * @param list<string> $command
     */
    protected function executeCommand(array $command): array
    {
        $this->lastCommand = \implode(' ', $command);
        \file_put_contents($command[\count($command) - 1], 'output');

        return [0, 'output', 'errorOutput'];
    }

    protected function checkOutput(string $output, string $command): void
    {
        // let's say everything went right
    }
}
