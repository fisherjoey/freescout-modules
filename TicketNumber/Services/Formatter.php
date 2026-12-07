<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber\Services;

/**
 * Validates and renders ticket reference formats such as "CC-{number:5}".
 *
 * A format is admin input, so it is parsed against a fixed token whitelist and
 * a fixed set of literal characters. Nothing in it is ever evaluated.
 */
class Formatter
{
    const MAX_FORMAT_LENGTH = 40;
    const MAX_REFERENCE_LENGTH = 60;
    const MAX_PAD = 10;

    /** Literal characters allowed between tokens. */
    const LITERAL_PATTERN = '/^[A-Za-z0-9._\/-]*\z/';

    /** One token: {name} or {name:N}. */
    const TOKEN_PATTERN = '/\{([A-Za-z]+)(?::(\d{1,2}))?\}/';

    const TOKENS = ['number', 'YYYY', 'YY', 'MM', 'mailbox'];

    /**
     * Returns a list of problems with the format. Empty list means valid.
     */
    public static function validate($format)
    {
        $errors = [];
        if (!is_string($format) || $format === '') {
            return ['The format is empty.'];
        }
        if (mb_strlen($format) > self::MAX_FORMAT_LENGTH) {
            return ['The format is longer than ' . self::MAX_FORMAT_LENGTH . ' characters.'];
        }

        preg_match_all(self::TOKEN_PATTERN, $format, $m, PREG_SET_ORDER);
        $number_tokens = 0;
        foreach ($m as $token) {
            $name = $token[1];
            $has_pad = isset($token[2]) && $token[2] !== '';
            if (!in_array($name, self::TOKENS, true)) {
                $errors[] = 'Unknown token {' . $name . '}.';
                continue;
            }
            if ($has_pad && $name !== 'number') {
                $errors[] = 'Only {number} takes a width, as in {number:5}.';
            }
            if ($has_pad && ((int) $token[2] < 1 || (int) $token[2] > self::MAX_PAD)) {
                $errors[] = 'The width in {number:N} must be between 1 and ' . self::MAX_PAD . '.';
            }
            if ($name === 'number') {
                $number_tokens++;
            }
        }

        $literal = preg_replace(self::TOKEN_PATTERN, '', $format);
        if (!preg_match(self::LITERAL_PATTERN, $literal)) {
            $errors[] = 'Only letters, digits and . _ / - are allowed outside tokens.';
        }
        if ($number_tokens !== 1) {
            $errors[] = 'The format must contain {number} (or {number:N}) exactly once.';
        }
        if ($literal === '' && !$errors) {
            // "{YYYY}{number}" would render as plain digits, which reads like a core
            // conversation number. Require at least one literal character.
            $errors[] = 'Add a prefix or separator (for example "CC-" or "-") so references cannot be mistaken for plain conversation numbers.';
        }

        return array_values(array_unique($errors));
    }

    public static function isValid($format)
    {
        return count(self::validate($format)) === 0;
    }

    /**
     * Render a reference. Throws on an invalid format or number.
     *
     * @param string             $format
     * @param int                $number     the per-mailbox sequence number
     * @param int                $mailbox_id
     * @param \DateTimeInterface $date       the issue date (injectable clock)
     */
    public static function render($format, $number, $mailbox_id, \DateTimeInterface $date)
    {
        $errors = self::validate($format);
        if ($errors) {
            throw new \InvalidArgumentException(implode(' ', $errors));
        }
        if (!is_int($number) || $number < 1) {
            throw new \InvalidArgumentException('The number must be a positive integer.');
        }

        $result = preg_replace_callback(self::TOKEN_PATTERN, function ($t) use ($number, $mailbox_id, $date) {
            switch ($t[1]) {
                case 'number':
                    $pad = isset($t[2]) && $t[2] !== '' ? (int) $t[2] : 0;
                    return $pad ? str_pad((string) $number, $pad, '0', STR_PAD_LEFT) : (string) $number;
                case 'YYYY':
                    return $date->format('Y');
                case 'YY':
                    return $date->format('y');
                case 'MM':
                    return $date->format('m');
                case 'mailbox':
                    return (string) (int) $mailbox_id;
            }
            // Unreachable: validate() rejected unknown tokens.
            throw new \InvalidArgumentException('Unknown token.');
        }, $format);

        if (strlen($result) > self::MAX_REFERENCE_LENGTH) {
            throw new \InvalidArgumentException('The reference is too long.');
        }

        return $result;
    }
}
