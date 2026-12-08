<?php

namespace App\Support;

use Illuminate\Hashing\BcryptHasher;
use InvalidArgumentException;

class NativePasswordHasher extends BcryptHasher
{
    public function make(#[\SensitiveParameter] $value, array $options = [])
    {
        if ($this->limit && strlen($value) > $this->limit) {
            throw new InvalidArgumentException('The value exceeds the configured password size limit.');
        }

        return password_hash($value, PASSWORD_DEFAULT, ['cost' => $this->cost($options)]);
    }

    // The inherited check uses password_verify and retains configured Bcrypt validation.
    public function needsRehash($hashedValue, array $options = [])
    {
        return password_needs_rehash($hashedValue, PASSWORD_DEFAULT, ['cost' => $this->cost($options)]);
    }
}
