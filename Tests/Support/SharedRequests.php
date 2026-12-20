<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Support;

/**
 * A request to the frontend builds its own container. This hands the same list of answers to it and
 * to the test.
 */
final class SharedRequests
{
    private static ?ScriptedRequestFactory $factory = null;

    public static function factory(): ScriptedRequestFactory
    {
        return self::$factory ??= new ScriptedRequestFactory();
    }

    public static function reset(): void
    {
        self::$factory = null;
    }
}
