<?php

declare(strict_types=1);

namespace App\Ml;

/** The 22 raw model inputs, in the exact order the scikit-learn pipeline was trained on. */
final class FeatureSchema
{
    public const CATEGORICAL = ['Gender', 'Customer Type', 'Type of Travel', 'Class'];

    public const FEATURES = [
        'Gender', 'Customer Type', 'Age', 'Type of Travel', 'Class', 'Flight Distance',
        'Inflight wifi service', 'Departure/Arrival time convenient', 'Ease of Online booking',
        'Gate location', 'Food and drink', 'Online boarding', 'Seat comfort',
        'Inflight entertainment', 'On-board service', 'Leg room service', 'Baggage handling',
        'Checkin service', 'Inflight service', 'Cleanliness',
        'Departure Delay in Minutes', 'Arrival Delay in Minutes',
    ];

    /**
     * Validates shape and types before the request reaches the ML service.
     *
     * @param array<string, mixed> $input
     * @return array<string, string> field => problem (empty when valid)
     */
    public static function validate(array $input): array
    {
        $errors = [];
        foreach (self::FEATURES as $name) {
            if (!array_key_exists($name, $input) || $input[$name] === null || $input[$name] === '') {
                $errors[$name] = 'missing';
            } elseif (in_array($name, self::CATEGORICAL, true)) {
                if (!is_string($input[$name])) {
                    $errors[$name] = 'must be a string';
                }
            } elseif (!is_int($input[$name]) && !is_float($input[$name])) {
                $errors[$name] = 'must be a number';
            }
        }
        foreach (array_keys($input) as $name) {
            if (!in_array($name, self::FEATURES, true)) {
                $errors[(string) $name] = 'unknown field';
            }
        }

        return $errors;
    }
}
