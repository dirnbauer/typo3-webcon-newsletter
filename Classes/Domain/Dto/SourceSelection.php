<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use Webconsulting\WebconNewsletter\Domain\Enum\AgeDirection;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * One line of step 2: fixed records, one node page, one news folder, or one preset. The issue keeps
 * the list as JSON ("sources"), so "Collect" can be repeated.
 */
final readonly class SourceSelection
{
    /**
     * @param string $source identifier of the content source
     * @param list<int> $uids
     * @param string $preset key of the preset this line came from, empty for a line of the editor
     * @param array<string, string> $options
     */
    public function __construct(
        public string $source,
        public SourceMode $mode,
        public array $uids,
        public int $depth = 1,
        public ?int $ageDays = null,
        public AgeDirection $direction = AgeDirection::Newer,
        public string $preset = '',
        public array $options = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $age = $data['age'] ?? null;

        return new self(
            source: Cast::string($data['source'] ?? ''),
            mode: SourceMode::tryFrom(Cast::string($data['mode'] ?? '')) ?? SourceMode::Fixed,
            uids: Cast::uids($data['uids'] ?? []),
            depth: Cast::int($data['depth'] ?? 1, 1),
            ageDays: $age === null || $age === '' ? null : max(0, Cast::int($age)),
            direction: AgeDirection::tryFrom(Cast::string($data['direction'] ?? '')) ?? AgeDirection::Newer,
            preset: Cast::string($data['preset'] ?? ''),
            options: array_map(Cast::string(...), Cast::map($data['options'] ?? [])),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'source' => $this->source,
            'mode' => $this->mode->value,
            'uids' => $this->uids,
            'depth' => $this->depth,
            'age' => $this->ageDays,
            'direction' => $this->direction->value,
            'preset' => $this->preset,
            'options' => $this->options,
        ];
    }
}
