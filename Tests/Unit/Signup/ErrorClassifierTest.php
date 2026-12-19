<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Signup;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Http\JsonResponse;
use Webconsulting\WebconNewsletter\Domain\Enum\ErrorClass;
use Webconsulting\WebconNewsletter\Domain\ErrorCode;
use Webconsulting\WebconNewsletter\Signup\ErrorClassifier;
use Webconsulting\WebconNewsletter\Transport\Brevo\ErrorMapper;

/** One case per row of the table "How Brevo's answers map to the classes" (plan, section 9). */
final class ErrorClassifierTest extends TestCase
{
    #[Test]
    #[DataProvider('answers')]
    public function anAnswerOfBrevoLeadsToItsClassAndCode(int $status, string $code, string $message, ErrorCode $expected, ErrorClass $class): void
    {
        $error = ErrorMapper::fromResponse('requestDoubleOptIn', new JsonResponse(['code' => $code, 'message' => $message], $status));

        $result = (new ErrorClassifier())->classify($error);

        self::assertSame($expected, $result);
        self::assertSame($class, $result->errorClass());
    }

    /**
     * @return iterable<string, array{int, string, string, ErrorCode, ErrorClass}>
     */
    public static function answers(): iterable
    {
        $temporary = ErrorClass::Temporary;
        $broken = ErrorClass::Configuration;
        yield 'address refused' => [400, 'invalid_parameter', 'Invalid email address', ErrorCode::AddressRefused, ErrorClass::InputInvalid];
        yield 'address named in full' => [400, 'invalid_parameter', 'person@example.org is not a valid address', ErrorCode::AddressRefused, ErrorClass::InputInvalid];
        yield 'address missing' => [400, 'missing_parameter', 'email is missing', ErrorCode::AddressRefused, ErrorClass::InputInvalid];
        yield 'template refused' => [400, 'invalid_parameter', 'templateId is not valid', ErrorCode::TemplateMissing, $broken];
        yield 'template missing' => [400, 'missing_parameter', 'templateId is missing', ErrorCode::TemplateMissing, $broken];
        yield 'template out of range' => [400, 'out_of_range', 'templateId is out of range', ErrorCode::TemplateMissing, $broken];
        yield 'template unknown' => [404, 'document_not_found', 'Template does not exist', ErrorCode::TemplateMissing, $broken];
        yield 'list unknown, 404' => [404, 'document_not_found', 'List ID does not exist', ErrorCode::ListMissing, $broken];
        yield 'list unknown, 400' => [400, 'document_not_found', 'List ID does not exist', ErrorCode::ListMissing, $broken];
        yield 'list refused' => [400, 'invalid_parameter', 'includeListIds is not valid', ErrorCode::ListMissing, $broken];
        yield 'account under validation' => [400, 'account_under_validation', 'Your account is under validation', ErrorCode::AccountNotReady, $broken];
        yield 'permission denied' => [400, 'permission_denied', 'Permission denied', ErrorCode::AccountNotReady, $broken];
        yield 'credits, 400' => [400, 'not_enough_credits', 'Not enough credits', ErrorCode::PlanOrCredits, $broken];
        yield 'credits, 402' => [402, 'not_enough_credits', 'Not enough credits', ErrorCode::PlanOrCredits, $broken];
        yield 'key refused' => [401, 'unauthorized', 'Key not found', ErrorCode::KeyMissingOrRefused, $broken];
        yield 'forbidden' => [403, 'permission_denied', 'Forbidden', ErrorCode::AccountNotReady, $broken];
        yield 'not in the plan' => [405, 'method_not_allowed', 'Not allowed', ErrorCode::PlanOrCredits, $broken];
        yield 'any other 400' => [400, 'bad_request', 'Something about an email', ErrorCode::RequestRefused, $broken];
        yield 'a field of ours' => [400, 'invalid_parameter', 'redirectionUrl is not valid', ErrorCode::RequestRefused, $broken];
        yield 'too early' => [425, '', '', ErrorCode::BrevoServerError, $temporary];
        yield 'rate limit' => [429, 'too_many_requests', '', ErrorCode::BrevoRateLimit, $temporary];
        foreach ([500, 502, 503, 504] as $status) {
            yield 'server error ' . $status => [$status, '', '', ErrorCode::BrevoServerError, $temporary];
        }
    }

    #[Test]
    public function noConnectionAndNoAnswerAreDifferentCodes(): void
    {
        $request = new Request('POST', 'https://api.example/');
        $classifier = new ErrorClassifier();

        self::assertSame(ErrorCode::Unreachable, $classifier->classify(ErrorMapper::fromThrowable('x', new ConnectException('', $request))));
        self::assertSame(ErrorCode::Timeout, $classifier->classify(ErrorMapper::fromThrowable('x', new \RuntimeException('cURL error 28'))));
    }

    #[Test]
    public function aDuplicateIsNoError(): void
    {
        $duplicate = ErrorMapper::fromResponse('requestDoubleOptIn', new JsonResponse(['code' => 'duplicate_parameter', 'message' => 'Contact already exists'], 400));
        $other = ErrorMapper::fromResponse('requestDoubleOptIn', new JsonResponse(['code' => 'invalid_parameter', 'message' => 'x'], 400));

        self::assertTrue((new ErrorClassifier())->isAlreadyKnown($duplicate));
        self::assertFalse((new ErrorClassifier())->isAlreadyKnown($other));
    }
}
