<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Exception;

/** The AI gave no usable summary. The item keeps its text. */
final class SummaryException extends NewsletterException {}
