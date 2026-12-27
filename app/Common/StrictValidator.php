<?php

namespace App\Common;

use Illuminate\Validation\Validator;

/**
 * A validator that also runs the rules on blank strings. Laravel skips non implicit rules for "" and "  ", which would
 * let {"price": ""} through an integer rule and {"name": ""} through min:1; the contract has no such exception.
 */
final class StrictValidator extends Validator
{
    protected function presentOrRuleIsImplicit($rule, $attribute, $value)
    {
        return $this->validatePresent($attribute, $value) || $this->isImplicit($rule);
    }
}
