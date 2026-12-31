<?php

declare(strict_types=1);

namespace TheFrosty\WpStopCommentSpam;

use TheFrosty\WpStopCommentSpam\Comments\Reason;
use TheFrosty\WpUtilities\Api\TransientsTrait;
use function apply_filters;
use function bin2hex;
use function count;
use function ctype_digit;
use function explode;
use function hash_equals;
use function hash_hmac;
use function implode;
use function max;
use function random_bytes;
use function time;
use function wp_salt;
use const DAY_IN_SECONDS;

/**
 * Class Token
 * A signed, single-use token for one post's comment form. It says when it was made, so a comment that comes too soon
 * after it, or too late, is refused. Nothing is stored until a token is used.
 * @package TheFrosty\WpStopCommentSpam
 */
final class Token
{

    use TransientsTrait;

    public const string FILTER_MAX_AGE = 'wp_stop_comment_spam_token_max_age';
    public const string FILTER_MIN_AGE = 'wp_stop_comment_spam_token_min_age';

    private const string ALGORITHM = 'sha256';

    /** Seconds a token can be used for: long enough for a tab that's left open. */
    private const int MAX_AGE = DAY_IN_SECONDS;

    /** Seconds between a token and its comment: less than a person needs to write one. */
    private const int MIN_AGE = 3;
    private const int NONCE_BYTES = 8;
    private const int PARTS = 3;
    private const string SALT_SCHEME = 'nonce';
    private const string SEPARATOR = '.';
    private const string SEPARATOR_PAYLOAD = '|';
    private const string TRANSIENT_PREFIX = '_wscs_used_';

    /**
     * Create a token for a post.
     * @param int $post_id
     * @param int|null $now The current time, for tests.
     * @return string "{issued}.{nonce}.{signature}"
     */
    public function create(int $post_id, ?int $now = null): string
    {
        $issued = (string)($now ?? time());
        $nonce = bin2hex(random_bytes(self::NONCE_BYTES));

        return implode(self::SEPARATOR, [$issued, $nonce, $this->sign($post_id, $issued, $nonce)]);
    }

    /**
     * Why a token can't be used for a comment on a post, or null when it can.
     * @param string $token
     * @param int $post_id
     * @param int|null $now The current time, for tests.
     * @return Reason|null
     */
    public function verify(string $token, int $post_id, ?int $now = null): ?Reason
    {
        if ($token === '') {
            return Reason::TokenMissing;
        }

        $parts = explode(self::SEPARATOR, $token);
        if (count($parts) !== self::PARTS || !ctype_digit($parts[0])) {
            return Reason::TokenInvalid;
        }

        [$issued, $nonce, $signature] = $parts;
        if (!hash_equals($this->sign($post_id, $issued, $nonce), $signature)) {
            return Reason::TokenInvalid;
        }

        $age = ($now ?? time()) - (int)$issued;

        return match (true) {
            // A token from the future can only be a clock that went back; it's signed, so let it wait.
            $age < $this->getMinAge() => Reason::TokenTooFast,
            $age > $this->getMaxAge() => Reason::TokenExpired,
            $this->isUsed($token) => Reason::TokenUsed,
            default => null,
        };
    }

    /**
     * Remember a token, so that it can't be used again. It's forgotten once it has expired anyway.
     * @param string $token
     * @return bool
     */
    public function setUsed(string $token): bool
    {
        return $this->setTransient($this->getKey($token), 1, $this->getMaxAge());
    }

    /**
     * Was a token used already?
     * @param string $token
     * @return bool
     */
    public function isUsed(string $token): bool
    {
        return $this->getTransient($this->getKey($token)) !== false;
    }

    /**
     * Seconds a token can be used for.
     * @return int
     */
    public function getMaxAge(): int
    {
        /**
         * Filters how many seconds a token can be used for.
         * @param int $seconds
         */
        return max($this->getMinAge(), (int)apply_filters(self::FILTER_MAX_AGE, self::MAX_AGE));
    }

    /**
     * Seconds that have to pass between a token and its comment.
     * @return int
     */
    public function getMinAge(): int
    {
        /**
         * Filters how many seconds have to pass between a token and its comment. 0 turns the wait off.
         * @param int $seconds
         */
        return max(0, (int)apply_filters(self::FILTER_MIN_AGE, self::MIN_AGE));
    }

    /**
     * @param string $token
     * @return string
     */
    private function getKey(string $token): string
    {
        return $this->getTransientKey($token, self::TRANSIENT_PREFIX);
    }

    /**
     * Sign a token's parts with a key that only this site has.
     * @param int $post_id
     * @param string $issued
     * @param string $nonce
     * @return string
     */
    private function sign(int $post_id, string $issued, string $nonce): string
    {
        return hash_hmac(
            self::ALGORITHM,
            implode(self::SEPARATOR_PAYLOAD, [self::class, $post_id, $issued, $nonce]),
            wp_salt(self::SALT_SCHEME)
        );
    }
}
