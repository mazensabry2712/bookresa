<?php

namespace App\\Domain\\Assistant\\Enums;

enum AssistantConversationStatus: string
{
    case Active = 'active';
    case HumanHandoff = 'human_handoff';
    case Closed = 'closed';
}
