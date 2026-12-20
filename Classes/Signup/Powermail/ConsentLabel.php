<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Powermail;

use In2code\Powermail\Domain\Model\Answer;
use In2code\Powermail\Domain\Model\Field;
use In2code\Powermail\Domain\Model\Form;
use In2code\Powermail\Domain\Model\Mail;
use In2code\Powermail\Domain\Model\Page;
use Webconsulting\WebconNewsletter\Support\Cast;

/** What the person read before saying yes, as plain text for the consent record. */
readonly class ConsentLabel
{
    /** @param string $marker empty: the form itself is the sign-up, so all of its texts count */
    public function of(Mail $mail, string $marker): string
    {
        if ($marker === '') {
            return $this->ofForm($mail);
        }
        $answer = $mail->getAnswersByFieldMarker()[$marker] ?? null;
        $field = $answer instanceof Answer ? $answer->getField() : null;
        if (!$answer instanceof Answer || !$field instanceof Field) {
            return '';
        }
        $ticked = $this->ticked($answer);
        $options = [];
        foreach ($field->getModifiedSettings() as $option) {
            if (in_array(Cast::string($option['value'] ?? ''), $ticked, true)) {
                $options[] = Cast::string($option['label'] ?? '');
            }
        }

        // Without a title, or with the style "nolabel", Powermail shows the option only.
        return self::join($field->getCss() === 'nolabel' ? '' : $field->getTitle(), ...$options, ...[$field->getDescription()]);
    }

    /** Only a checkbox can be ticked: a "no" in a select box is an answer too. */
    public function isTicked(?Answer $answer): bool
    {
        return $answer?->getField()?->getType() === 'check' && $this->ticked($answer) !== [];
    }

    /**
     * @return list<string>
     */
    private function ticked(Answer $answer): array
    {
        return array_values(array_filter(array_map(Cast::string(...), (array)$answer->getValue()), static fn(string $value): bool => $value !== ''));
    }

    private function ofForm(Mail $mail): string
    {
        $form = $mail->getForm();
        if (!$form instanceof Form) {
            return '';
        }
        $lines = [$form->getTitle()];
        foreach ($form->getPages() as $page) {
            if (!$page instanceof Page) {
                continue;
            }
            foreach ($page->getFields() as $field) {
                if ($field instanceof Field) {
                    $lines[] = match ($field->getType()) {
                        'text', 'html' => $field->getText(),
                        'submit' => $field->getTitle(),
                        default => $field->getDescription(),
                    };
                }
            }
        }

        return self::join(...$lines);
    }

    private static function join(string ...$lines): string
    {
        $lines = array_map(static fn(string $line): string => trim(html_entity_decode(strip_tags($line), ENT_QUOTES | ENT_HTML5)), $lines);

        return implode("\n", array_unique(array_filter($lines, static fn(string $line): bool => $line !== '')));
    }
}
