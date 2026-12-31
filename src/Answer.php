<?php

declare(strict_types=1);

namespace Dbsnag;

/** What a person can say about a column, apart from the kind of personal data in it */
enum Answer: string
{
    /** Nothing personal in it: copied as it is */
    case Keep = 'keep';
    /** Texts in which personal data may stand somewhere */
    case Text = 'text';
    /** Every word becomes another one, for texts that say too much */
    case Filler = 'filler';
    /** Not to be copied */
    case Empty = 'empty';
}
