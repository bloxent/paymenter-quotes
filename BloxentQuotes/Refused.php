<?php

namespace Paymenter\Extensions\Others\BloxentQuotes;

use App\Exceptions\DisplayException;

/** Says no, in the language of the one who asked. The shop shows it as a notice. */
class Refused extends DisplayException
{
    public function __construct(public readonly string $why, public readonly array $with = [])
    {
        parent::__construct(__("bxquotes::t.$why", $with));
    }
}
