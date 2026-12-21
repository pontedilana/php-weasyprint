<?php

namespace Pontedilana\PhpWeasyPrint;

/**
 * How a WeasyPrint option takes its value on the command line.
 *
 * @internal
 */
enum OptionType
{
    /** No value: `true` adds the flag. */
    case Flag;

    /** One string value. */
    case Value;

    /** One integer value. */
    case Integer;

    /** One or more string values, each passed as its own `--name=value`. */
    case Repeatable;
}
