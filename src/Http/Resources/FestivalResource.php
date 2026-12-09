<?php

namespace HashtagCms\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class FestivalResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {

        return [
            'id' => $this->id,
            'name' => $this->name,
            'image' => $this->image,
            'bodyCss' => $this->body_css,
            'lottie' => $this->lottie,
            'lottieAttributes' => [
                'background' => $this->background,
                'speed' => $this->speed,
                'mode' => $this->play_mode,
                'autoplay' => self::isOn($this->autoplay),
                'loop' => self::isOn($this->loop),
                'controls' => self::isOn($this->controls),
                'hover' => self::isOn($this->hover),
                'direction' => $this->direction,

            ],
            'lottieStyles' => [
                'width' => $this->width,
                'height' => $this->height,
                'position' => $this->position_css,
                'top' => $this->top,
                'left' => $this->left,
                'zIndex' => $this->z_index,
            ],
            'lottieHideOnComplete' => self::isOn($this->hide_on_complete),
            'startDate' => $this->start_date,
            'endDate' => $this->end_date,
            'position' => $this->position,
            'extra' => $this->extra,
        ];
    }

    /**
     * A flag column read as a boolean: MySQL and SQLite give 1/0 (or "1"/"0"), PostgreSQL gives true/false.
     */
    private static function isOn($value): bool
    {
        return (int) $value === 1;
    }
}
