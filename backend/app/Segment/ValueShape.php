<?php

declare(strict_types=1);

namespace App\Segment;

/** What a condition's `value` looks like for an operator; the parser checks it and the rule editor draws its inputs from it. */
enum ValueShape: string
{
    case None = 'none';
    case Single = 'single';
    case List = 'list';
    case Range = 'range';
    case Days = 'days';
}
