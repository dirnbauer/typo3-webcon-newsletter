<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconNewsletter\Domain\Model\NewsletterFieldTrait;

final class NewsletterFieldTest extends TestCase
{
    #[Test]
    public function aCustomMemberModelStartsUncheckedAndAllowsWithdrawal(): void
    {
        $member = new class {
            use NewsletterFieldTrait;
        };
        self::assertFalse($member->getTxWebconnewsletterSubscribe());
        $member->setTxWebconnewsletterSubscribe(true);
        self::assertTrue($member->getTxWebconnewsletterSubscribe());
        $member->setTxWebconnewsletterSubscribe(false);
        self::assertFalse($member->getTxWebconnewsletterSubscribe());
    }
}
