<?php

namespace App\DTO;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * Title and tab names of a spreadsheet, as returned by a SpreadsheetReader.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class SpreadsheetMetadata implements Arrayable, JsonSerializable
{
    /**
     * @param  list<string>  $tabs
     */
    public function __construct(
        public string $title,
        public array $tabs,
    ) {}

    /** @return array{title: string, tabs: list<string>} */
    public function toArray(): array
    {
        return ['title' => $this->title, 'tabs' => $this->tabs];
    }

    /** @return array{title: string, tabs: list<string>} */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
