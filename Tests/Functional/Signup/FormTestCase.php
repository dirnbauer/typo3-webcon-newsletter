<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Signup;

use Psr\Http\Message\ResponseInterface;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use Webconsulting\WebconNewsletter\Tests\Support\SharedRequests;

/** Opens a page with a form, fills it in and sends it as a browser without JavaScript does. */
abstract class FormTestCase extends SignupTestCase
{
    protected const string BASE = 'https://newsletter.example';
    protected const string PAGE_FIXTURE = __DIR__ . '/Fixtures/Extensions/signup_page';

    /** @var array<string, string> */
    private array $cookies = [];

    protected function setUp(): void
    {
        SharedRequests::reset();
        parent::setUp();
    }

    protected function open(string $path, int $frontendUser = 0): ResponseInterface
    {
        return $this->send(new InternalRequest(self::BASE . $path), $frontendUser);
    }

    /**
     * @param string $form XPath condition that the form on the page meets
     * @param array<string, string|null> $values by the name of the field; null leaves the field out
     */
    protected function submit(string $path, string $form, array $values, int $frontendUser = 0): ResponseInterface
    {
        $form = $this->form((string)$this->open($path, $frontendUser)->getBody(), $form);
        $pairs = [];
        foreach ([...$form['fields'], ...$values] as $name => $value) {
            if ($value !== null) {
                $pairs[] = rawurlencode($name) . '=' . rawurlencode($value);
            }
        }
        parse_str(implode('&', $pairs), $body);
        $action = $form['action'];
        $request = (new InternalRequest(str_starts_with($action, 'http') ? $action : self::BASE . $action))->withMethod('POST')->withParsedBody($body);
        // Left empty, the testing framework would build it from the parsed body, which it cannot for nested fields.
        $request->getBody()->write(implode('&', $pairs));

        return $this->send($request, $frontendUser);
    }

    /**
     * @return array{action: string, fields: array<string, string>} what a browser sends when nothing is touched
     */
    protected function form(string $html, string $condition): array
    {
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8">' . $html, LIBXML_NOERROR);
        $xpath = new \DOMXPath($document);
        $form = $xpath->query(sprintf('//form[%s]', $condition)) ?: null;
        $form = $form?->item(0);
        self::assertInstanceOf(\DOMElement::class, $form, 'No form with ' . $condition . ' in: ' . strip_tags($html));
        $fields = [];
        foreach ($xpath->query('.//input[@name] | .//textarea[@name] | .//select[@name]', $form) ?: [] as $field) {
            if (!$field instanceof \DOMElement || in_array($field->getAttribute('type'), ['submit', 'file'], true)) {
                continue;
            }
            if (in_array($field->getAttribute('type'), ['checkbox', 'radio'], true) && !$field->hasAttribute('checked')) {
                continue;
            }
            $fields[$field->getAttribute('name')] = $field->getAttribute('value');
        }

        return ['action' => $form->getAttribute('action'), 'fields' => $fields];
    }

    /** The visible text of a page, with single spaces. */
    protected function text(ResponseInterface $response): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)$response->getBody()))));
    }

    private function send(InternalRequest $request, int $frontendUser): ResponseInterface
    {
        if ($this->cookies !== []) {
            $request = $request->withCookieParams($this->cookies);
        }
        $response = $this->executeFrontendSubRequest($request, $frontendUser > 0 ? (new InternalRequestContext())->withFrontendUserId($frontendUser) : null);
        foreach ($response->getHeader('Set-Cookie') as $cookie) {
            [$name, $value] = explode('=', explode(';', $cookie)[0], 2) + [1 => ''];
            $this->cookies[$name] = rawurldecode($value);
        }

        return $response;
    }
}
