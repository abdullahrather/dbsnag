<?php

declare(strict_types=1);

namespace Dbsnag\Find;

enum Certainty: string
{
    /** Name and content agree, or the content leaves no doubt */
    case Sure = 'sure';
    case Likely = 'likely';
    /** Worth a look, but more likely something else */
    case Possible = 'possible';
}
