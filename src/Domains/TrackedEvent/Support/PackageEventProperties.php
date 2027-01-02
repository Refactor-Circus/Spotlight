<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Support;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The properties of an event a package named without a resolver: what it is
 * about, never what anyone typed. Each public model gives its key
 * (`$team` => `team_id`), and each enum, number and boolean its value. Text,
 * arrays and other objects are left out, since they may hold personal data.
 */
final class PackageEventProperties
{
    /**
     * @return array<string, bool|float|int|string>
     */
    public static function of(object $event): array
    {
        $properties = [];

        foreach (get_object_vars($event) as $name => $value) {
            $name = Str::snake($name);

            if ($value instanceof Model) {
                $key = $value->getKey();

                if (is_int($key) || is_string($key)) {
                    $properties[$name.'_id'] = $key;
                }
            } elseif ($value instanceof BackedEnum) {
                $properties[$name] = $value->value;
            } elseif (is_int($value) || is_float($value) || is_bool($value)) {
                $properties[$name] = $value;
            }
        }

        return $properties;
    }
}
