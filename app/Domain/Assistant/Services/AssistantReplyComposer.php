<?php

namespace App\Domain\Assistant\Services;

use App\Domain\Assistant\Enums\AssistantIntent;
use App\Domain\Scheduling\Services\AvailabilityService;
use App\Domain\Service\Models\Service;
use App\Domain\Staff\Models\StaffProfile;
use App\Domain\Tenant\Services\CurrentTenant;
use Carbon\CarbonImmutable;
use LogicException;

final class AssistantReplyComposer
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly CurrentTenant $currentTenant,
    ) {
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function reply(AssistantIntent $intent, array $context, string $locale): string
    {
        $locale = $locale === 'ar' ? 'ar' : 'en';

        return match ($intent) {
            AssistantIntent::Greeting => $locale === 'ar'
                ? 'أهلاً بيك! أنا مساعد الاستقبال في BookResa. أقدر أساعدك تعرف الخدمات والأسعار أو تراجع المواعيد المتاحة.'
                : 'Welcome! I am the BookResa reception assistant. I can help with services, prices, and actual availability.',
            AssistantIntent::ListServices => $this->serviceCatalog($locale),
            AssistantIntent::CheckAvailability => $this->availabilityReply($context, $locale),
            AssistantIntent::BookAppointment => $this->bookingReply($context, $locale),
            AssistantIntent::HumanHandoff => ($context['channel'] ?? null) === 'whatsapp'
                ? $this->whatsAppHumanHandoffReply($locale)
                : $this->humanHandoffReply($locale),
            AssistantIntent::Unknown => $locale === 'ar'
                ? 'أقدر أساعدك في معرفة الخدمات والأسعار أو مراجعة المواعيد المتاحة. ابعتلي سؤالك بالتحديد.'
                : 'I can help with services, prices, or checking available times. Tell me what you would like to know.',
        };
    }

    private function serviceCatalog(string $locale): string
    {
        $services = Service::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->limit(9)
            ->get();

        if ($services->isEmpty()) {
            return $locale === 'ar'
                ? 'مفيش خدمات متاحة للحجز حاليًا.'
                : 'There are no services available for booking right now.';
        }

        $lines = $services->map(function (Service $service) use ($locale): string {
            $name = $this->localizedValue($service->name, $locale, $locale === 'ar' ? 'خدمة' : 'Service');
            $price = number_format($service->price_minor / 100, 2, '.', ',');
            $duration = $service->duration_minutes;

            return $locale === 'ar'
                ? sprintf('• %s — %s %s — %d دقيقة', $name, $price, $service->currency, $duration)
                : sprintf('• %s — %s %s — %d minutes', $name, $price, $service->currency, $duration);
        })->all();

        $header = $locale === 'ar'
            ? 'دي الخدمات المتاحة وأسعارها المسجلة عند النشاط:'
            : 'These are the active services and prices recorded for this business:';

        if ($services->count() === 9) {
            $lines[] = $locale === 'ar'
                ? 'للاطلاع على باقي الخدمات، راجع القائمة الموجودة في صفحة الحجز.'
                : 'See the booking form for any additional services.';
        }

        return $header."\n".implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function availabilityReply(array $context, string $locale): string
    {
        $serviceId = (int) ($context['service_id'] ?? 0);
        $date = $context['date'] ?? null;

        if ($serviceId < 1) {
            return $locale === 'ar'
                ? 'اختار الخدمة من قائمة الحجز الأول، عشان أقدر أراجع المواعيد المناسبة ليها.'
                : 'Choose a service in the booking form first so I can check its available times.';
        }

        if (!is_string($date) || $date === '') {
            return $locale === 'ar'
                ? 'تمام، حدد التاريخ في نموذج الحجز، وهراجعلك المواعيد المتاحة للخدمة دي.'
                : 'Select a date in the booking form and I will check the available times for this service.';
        }

        $service = Service::query()
            ->where('is_active', true)
            ->find($serviceId);

        if ($service === null) {
            return $locale === 'ar'
                ? 'الخدمة دي مش متاحة للحجز حاليًا. اختار خدمة تانية من القائمة.'
                : 'That service is not currently available. Please choose another service from the list.';
        }

        $staff = null;
        $staffId = (int) ($context['staff_id'] ?? 0);

        if ($staffId > 0) {
            $staff = StaffProfile::query()->find($staffId);

            if ($staff === null) {
                return $locale === 'ar'
                    ? 'مقدم الخدمة المختار مش متاح. اختار مقدم خدمة تاني أو سيب الاختيار تلقائي.'
                    : 'The selected provider is not available. Choose another provider or use automatic selection.';
            }
        }

        $timezone = (string) data_get(
            $this->currentTenant->get()?->profile,
            'timezone',
            config('app.timezone', 'UTC'),
        );

        try {
            $slots = $this->availability->slots(
                $service,
                CarbonImmutable::parse($date, $timezone),
                $staff,
            );
        } catch (LogicException) {
            return $locale === 'ar'
                ? 'مش قادر أراجع المواعيد بالاختيارات دي. راجع الخدمة ومقدم الخدمة وحاول تاني.'
                : 'I could not check availability with those selections. Review the service and provider, then try again.';
        }

        $times = collect($slots)
            ->map(fn (array $slot): string => $slot['start']->format('H:i'))
            ->unique()
            ->values()
            ->all();

        if ($times === []) {
            return $locale === 'ar'
                ? 'مفيش مواعيد متاحة للخدمة دي في التاريخ المختار. جرّب تاريخ تاني من نموذج الحجز.'
                : 'There are no available times for this service on the selected date. Try another date in the booking form.';
        }

        return $locale === 'ar'
            ? sprintf('المواعيد المتاحة يوم %s هي: %s.', $date, implode('، ', $times))
            : sprintf('Available times on %s: %s.', $date, implode(', ', $times));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function bookingReply(array $context, string $locale): string
    {
        $message = $locale === 'ar'
            ? 'أكيد. اختار الخدمة والتاريخ من صفحة الحجز عشان تشوف المواعيد المتاحة وتأكد الحجز بنفسك.'
            : 'Of course. Choose a service and date on the booking page to see availability and confirm your booking.';

        $bookingUrl = $context['booking_url'] ?? null;

        if (($context['channel'] ?? null) === 'whatsapp' && is_string($bookingUrl) && filter_var($bookingUrl, FILTER_VALIDATE_URL)) {
            return $message."\n".$bookingUrl;
        }

        return $message;
    }

    private function whatsAppHumanHandoffReply(string $locale): string
    {
        return $locale === 'ar'
            ? 'تم تسجيل طلبك للتحدث مع أحد أفراد فريق الاستقبال. المحادثة الآن في انتظار استلام الفريق، وسيتوقف الرد الآلي لحين استلامها.'
            : 'Your request to speak with a team member has been recorded. The conversation is waiting for the team, and automated replies are paused until they take over.';
    }

    private function humanHandoffReply(string $locale): string
    {
        $phone = $this->currentTenant->get()?->profile?->phone;

        if (filled($phone)) {
            return $locale === 'ar'
                ? sprintf('التواصل المباشر مع موظف من المحادثة مش متاح حاليًا، لكن تقدر تتواصل مع النشاط على %s.', $phone)
                : sprintf('Live staff chat is not available right now. You can contact the business at %s.', $phone);
        }

        return $locale === 'ar'
            ? 'التواصل المباشر مع موظف من المحادثة مش متاح حاليًا. استخدم بيانات التواصل الظاهرة في صفحة النشاط.'
            : 'Live staff chat is not available right now. Please use the contact details shown on the business page.';
    }

    /**
     * @param  array<string, mixed>|null  $values
     */
    private function localizedValue(?array $values, string $locale, string $fallback): string
    {
        $value = $values[$locale] ?? $values['en'] ?? $values['ar'] ?? null;

        return is_string($value) && trim($value) !== ''
            ? trim($value)
            : $fallback;
    }
}
