<?php

declare(strict_types=1);

namespace TheFrosty\WpStopCommentSpam\Comments;

/**
 * Enum Reason
 * Why a comment was blocked. The visitor never sees it: it's for the `Verification::ACTION_BLOCKED` action.
 * @package TheFrosty\WpStopCommentSpam\Comments
 */
enum Reason: string
{

    /** The field that people can't see has a value. */
    case Honeypot = 'honeypot';

    /** The token is older than its maximum age. */
    case TokenExpired = 'token_expired';

    /** The token is malformed, is for another post, or its signature is wrong. */
    case TokenInvalid = 'token_invalid';

    /** There's no token: the comment didn't come from the form in a browser. */
    case TokenMissing = 'token_missing';

    /** The comment came sooner after its token than a person can write one. */
    case TokenTooFast = 'token_too_fast';

    /** The token was already used for a comment. */
    case TokenUsed = 'token_used';

    /** Trackbacks are off. */
    case Trackback = 'trackback';
}
