<?php

namespace App\\Domain\\Assistant\\Enums;

enum AssistantMessageSender: string
{
    case Customer = 'customer';
    case Assistant = 'assistant';
    case Staff = 'staff';
}
