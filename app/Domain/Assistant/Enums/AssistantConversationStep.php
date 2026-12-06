<?php

namespace App\\Domain\\Assistant\\Enums;

enum AssistantConversationStep: string
{
    case Welcome = 'welcome';
    case ChooseService = 'choose_service';
    case ChooseDate = 'choose_date';
    case ChooseStaff = 'choose_staff';
    case ChooseSlot = 'choose_slot';
    case CollectCustomerDetails = 'collect_customer_details';
    case AwaitConfirmation = 'await_confirmation';
    case Completed = 'completed';
}
