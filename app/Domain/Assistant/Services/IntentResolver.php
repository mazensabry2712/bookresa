<?php

namespace App\Domain\Assistant\Services;

use App\Domain\Assistant\Enums\AssistantIntent;

final class IntentResolver
{
    public function __construct(
        private readonly MessageNormalizer $normalizer,
    ) {
    }

    public function resolve(string $message): AssistantIntent
    {
        $normalized = $this->normalizer->normalize($message);

        if ($normalized === '') {
            return AssistantIntent::Unknown;
        }

        if ($this->containsAny($normalized, [
            'موظف',
            'بشري',
            'خدمة العملاء',
            'اكلم حد',
            'اتكلم مع حد',
            'حد من الفريق',
            'شخص حقيقي',
            'human',
            'agent',
            'representative',
            'talk to someone',
            'speak to a person',
        ])) {
            return AssistantIntent::HumanHandoff;
        }

        if ($this->containsAny($normalized, [
            'متاح',
            'متاحة',
            'مواعيد متوفرة',
            'ميعاد فاضي',
            'مواعيد فاضية',
            'الساعة',
            'availability',
            'available',
            'open slot',
            'free slot',
        ])) {
            return AssistantIntent::CheckAvailability;
        }

        if ($this->containsAny($normalized, [
            'الخدمات',
            'اسعار',
            'بكام',
            'تكلفة',
            'السعر',
            'قائمة الخدمات',
            'بتقدموا ايه',
            'services',
            'price',
            'prices',
            'what do you offer',
        ])) {
            return AssistantIntent::ListServices;
        }

        if ($this->containsAny($normalized, [
            'احجز',
            'حجز',
            'موعد',
            'مواعيد',
            'حجزي',
            'booking',
            'appointment',
            'book',
        ])) {
            return AssistantIntent::BookAppointment;
        }

        if ($this->containsAny($normalized, [
            'السلام عليكم',
            'صباح الخير',
            'مساء الخير',
            'اهلا',
            'مرحبا',
            'hello',
            'hi',
            'hey',
            'salam',
        ])) {
            return AssistantIntent::Greeting;
        }

        return AssistantIntent::Unknown;
    }

    /**
     * @param  list<string>  $phrases
     */
    private function containsAny(string $message, array $phrases): bool
    {
        foreach ($phrases as $phrase) {
            if (str_contains($message, $phrase)) {
                return true;
            }
        }

        return false;
    }
}
