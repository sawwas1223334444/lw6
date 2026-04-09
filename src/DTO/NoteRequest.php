<?php

namespace App\DTO;

use Symfony\Component\Validator\Constraints as Assert;

class NoteRequest
{
    #[Assert\NotBlank(message: 'Title cannot be empty')]
    #[Assert\Length(min: 1, max: 255)]
    public string $title;

    public ?string $content = null;
}