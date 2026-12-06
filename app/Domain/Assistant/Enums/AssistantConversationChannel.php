<?php

namespace App\Domain\Assistant\Enums;

enum AssistantConversationChannel: string
{
    case Web = 'web';
    case WhatsApp = 'whatsapp';
}
