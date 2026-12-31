<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpStopCommentSpam;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use TheFrosty\WpStopCommentSpam\Comments\Reason;
use TheFrosty\WpStopCommentSpam\Token;
use function add_filter;
use function explode;
use function implode;
use function str_repeat;
use function strrev;
use const DAY_IN_SECONDS;

/**
 * Class TokenTest
 * @package TheFrosty\Tests\WpStopCommentSpam
 */
#[CoversClass(Token::class)]
class TokenTest extends TestCase
{

    private const int NOW = 1_800_000_000;
    private const int POST_ID = 12;

    private Token $token;

    /**
     * Set up.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->token = new Token();
    }

    /**
     * A token has its time, a random part and a signature, and no two are the same.
     */
    public function testCreate(): void
    {
        $token = $this->token->create(self::POST_ID, self::NOW);
        $parts = explode('.', $token);

        $this->assertCount(3, $parts);
        $this->assertSame((string)self::NOW, $parts[0]);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $parts[1]);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $parts[2]);
        $this->assertNotSame($token, $this->token->create(self::POST_ID, self::NOW));
        $this->assertStringStartsWith((string)time(), $this->token->create(self::POST_ID));
    }

    /**
     * A token is good from its minimum age until its maximum age.
     */
    public function testVerify(): void
    {
        $token = $this->token->create(self::POST_ID, self::NOW);

        $this->assertSame(Reason::TokenTooFast, $this->token->verify($token, self::POST_ID, self::NOW));
        $this->assertSame(Reason::TokenTooFast, $this->token->verify($token, self::POST_ID, self::NOW + 2));
        $this->assertSame(Reason::TokenTooFast, $this->token->verify($token, self::POST_ID, self::NOW - 60));
        $this->assertNull($this->token->verify($token, self::POST_ID, self::NOW + 3));
        $this->assertNull($this->token->verify($token, self::POST_ID, self::NOW + DAY_IN_SECONDS));
        $this->assertSame(
            Reason::TokenExpired,
            $this->token->verify($token, self::POST_ID, self::NOW + DAY_IN_SECONDS + 1)
        );
        $this->assertSame(Reason::TokenTooFast, $this->token->verify($this->token->create(self::POST_ID), self::POST_ID));
    }

    /**
     * A token is only good for its own post.
     */
    public function testVerifyAnotherPost(): void
    {
        $token = $this->token->create(self::POST_ID, self::NOW);

        $this->assertSame(Reason::TokenInvalid, $this->token->verify($token, self::POST_ID + 1, self::NOW + 60));
    }

    /**
     * A token that was changed, or isn't one, is refused.
     */
    #[DataProvider('providerInvalidTokens')]
    public function testVerifyInvalid(callable $change, Reason $expected): void
    {
        $token = $change($this->token->create(self::POST_ID, self::NOW));

        $this->assertSame($expected, $this->token->verify($token, self::POST_ID, self::NOW + 60));
    }

    /**
     * @return array<string, array{callable, Reason}>
     */
    public static function providerInvalidTokens(): array
    {
        $part = static fn(int $index, callable $change): callable => static function (string $token) use (
            $index,
            $change
        ): string {
            $parts = explode('.', $token);
            $parts[$index] = $change($parts[$index]);

            return implode('.', $parts);
        };

        return [
            'empty' => [static fn(): string => '', Reason::TokenMissing],
            'not a token' => [static fn(): string => 'token', Reason::TokenInvalid],
            'too many parts' => [static fn(string $token): string => "$token.1", Reason::TokenInvalid],
            'a newer time' => [$part(0, static fn(string $issued): string => (string)($issued + 30)), Reason::TokenInvalid],
            'a time that is no number' => [$part(0, static fn(): string => '-1'), Reason::TokenInvalid],
            'another random part' => [$part(1, strrev(...)), Reason::TokenInvalid],
            'another signature' => [$part(2, static fn(): string => str_repeat('0', 64)), Reason::TokenInvalid],
            'no signature' => [$part(2, static fn(): string => ''), Reason::TokenInvalid],
        ];
    }

    /**
     * A token can be used once.
     */
    public function testUsed(): void
    {
        $token = $this->token->create(self::POST_ID, self::NOW);
        $other = $this->token->create(self::POST_ID, self::NOW);
        $this->assertFalse($this->token->isUsed($token));

        $this->assertTrue($this->token->setUsed($token));
        $this->assertTrue($this->token->isUsed($token));
        $this->assertSame(Reason::TokenUsed, $this->token->verify($token, self::POST_ID, self::NOW + 60));
        $this->assertNull($this->token->verify($other, self::POST_ID, self::NOW + 60));
    }

    /**
     * Both ages can be changed, within reason.
     */
    public function testAges(): void
    {
        $this->assertSame(3, $this->token->getMinAge());
        $this->assertSame(DAY_IN_SECONDS, $this->token->getMaxAge());

        add_filter(Token::FILTER_MIN_AGE, static fn(): int => 10);
        add_filter(Token::FILTER_MAX_AGE, static fn(): int => 20);
        $token = $this->token->create(self::POST_ID, self::NOW);
        $this->assertSame(Reason::TokenTooFast, $this->token->verify($token, self::POST_ID, self::NOW + 9));
        $this->assertNull($this->token->verify($token, self::POST_ID, self::NOW + 10));
        $this->assertSame(Reason::TokenExpired, $this->token->verify($token, self::POST_ID, self::NOW + 21));

        add_filter(Token::FILTER_MIN_AGE, static fn(): int => -5, 20);
        add_filter(Token::FILTER_MAX_AGE, static fn(): int => -5, 20);
        $this->assertSame(0, $this->token->getMinAge());
        $this->assertSame(0, $this->token->getMaxAge());

        add_filter(Token::FILTER_MIN_AGE, static fn(): int => 30, 30);
        $this->assertSame(30, $this->token->getMaxAge(), 'The maximum age is never less than the minimum.');
    }
}
