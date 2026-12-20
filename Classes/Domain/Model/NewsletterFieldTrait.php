<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Model;

/**
 * The newsletter checkbox of a member. Extbase maps one class to femanager's user, so a project with
 * a user model of its own uses this trait in it.
 */
trait NewsletterFieldTrait
{
    protected bool $txWebconnewsletterSubscribe = false;

    public function getTxWebconnewsletterSubscribe(): bool
    {
        return $this->txWebconnewsletterSubscribe;
    }

    public function setTxWebconnewsletterSubscribe(bool $txWebconnewsletterSubscribe): void
    {
        $this->txWebconnewsletterSubscribe = $txWebconnewsletterSubscribe;
    }
}
