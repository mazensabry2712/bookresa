<?php

namespace App\Domain\Assistant\Enums;

enum AssistantIntent: string
{
    case Greeting = 'greeting';
    case ListServices = 'list_services';
    case CheckAvailability = 'check_availability';
    case BookAppointment = 'book_appointment';
    case HumanHandoff = 'human_handoff';
    case Unknown = 'unknown';
}
