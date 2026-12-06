<?php

namespace App\Domain\Assistant\Services;

use App\Domain\Assistant\Enums\AssistantConversationStep;
use App\Domain\Assistant\Models\AssistantConversation;
use App\Domain\Booking\Actions\CreateBooking;
use App\Domain\Booking\Services\WorkspacePaymentMethods;
use App\Domain\Scheduling\Services\AvailabilityService;
use App\Domain\Service\Models\Service;
use App\Domain\Staff\Enums\StaffStatus;
use App\Domain\Staff\Models\StaffProfile;
use App\Domain\Tenant\Services\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;

final class WhatsAppBookingAssistant
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly AvailabilityService $availability,
        private readonly CreateBooking $createBooking,
        private readonly WorkspacePaymentMethods $paymentMethods,
        private readonly MessageNormalizer $normalizer,
    ) {
    }

    public function reply(
        AssistantConversation $conversation,
        string $body,
        string $locale,
    ): string {
        $locale = $locale === 'ar' ? 'ar' : 'en';
        $normalized = $this->normalizer->normalize($body);
        $step = $conversation->current_step;
        $booking = data_get($conversation->state, 'booking_flow', []);

        if ($step === AssistantConversationStep::Completed) {
            if ($this->isNewBookingRequest($normalized)) {
                return $this->start($conversation, $locale);
            }

            $reference = (string) data_get($booking, 'booking_reference', '');

            return $locale === 'ar'
                ? sprintf('طلب الحجز السابق رقم %s تم استلامه بالفعل. لحجز موعد جديد، اكتب "حجز جديد".', $reference)
                : sprintf('Your previous booking request %s has already been received. Type "new booking" to book another appointment.', $reference);
        }

        if ($this->isCancellation($normalized)) {
            $this->reset($conversation);

            return $locale === 'ar'
                ? 'تم إيقاف خطوات الحجز. لو حبيت تبدأ من جديد، اكتب "عايز أحجز".'
                : 'The booking steps have been cancelled. Type "book an appointment" whenever you are ready to start again.';
        }

        if ($step === AssistantConversationStep::Welcome) {
            return $this->start($conversation, $locale);
        }

        switch ($step) {
            case AssistantConversationStep::ChooseService:
                return $this->chooseService($conversation, $booking, $body, $locale);

            case AssistantConversationStep::ChooseStaff:
                return $this->chooseStaff($conversation, $booking, $body, $locale);

            case AssistantConversationStep::ChooseDate:
                return $this->chooseDate($conversation, $booking, $body, $locale);

            case AssistantConversationStep::ChooseSlot:
                return $this->chooseSlot($conversation, $booking, $body, $locale);

            case AssistantConversationStep::CollectCustomerDetails:
                return $this->collectCustomerDetails($conversation, $booking, $body, $locale);

            case AssistantConversationStep::AwaitConfirmation:
                return $this->confirm($conversation, $booking, $normalized, $locale);

            default:
                return $this->start($conversation, $locale);
        }
    }

    private function start(AssistantConversation $conversation, string $locale): string
    {
        $tenant = $this->currentTenant->get();

        if ($tenant === null) {
            return $this->bookingPageMessage($conversation, $locale);
        }

        if (!$this->paymentMethods->allows($tenant, 'cash')) {
            $this->reset($conversation);

            return $this->bookingPageMessage($conversation, $locale);
        }

        $services = Service::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->limit(9)
            ->get();

        if ($services->isEmpty()) {
            $this->reset($conversation);

            return $locale === 'ar'
                ? 'مفيش خدمات مفعّلة للحجز حاليًا. تقدر تتواصل مع النشاط من بياناته الموجودة في صفحة الحجز.'
                : 'There are no active services available for booking right now. Please use the contact details on the booking page.';
        }

        $booking = [
            'service_options' => $services->modelKeys(),
        ];
        $this->move($conversation, AssistantConversationStep::ChooseService, $booking);

        $lines = $services->values()->map(function (Service $service, int $index) use ($locale): string {
            $name = $this->localized($service->name, $locale);
            $price = number_format($service->price_minor / 100, 2, '.', ',');

            return $locale === 'ar'
                ? sprintf('%d) %s — %s %s — %d دقيقة', $index + 1, $name, $price, $service->currency, $service->duration_minutes)
                : sprintf('%d) %s — %s %s — %d minutes', $index + 1, $name, $price, $service->currency, $service->duration_minutes);
        })->all();

        $heading = $locale === 'ar'
            ? "أهلاً بيك. نبدأ حجز موعد جديد.\nاختار الخدمة بكتابة رقمها:"
            : "Welcome. Let's book a new appointment.\nChoose a service by replying with its number:";

        return $heading."\n".implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $booking
     */
    private function chooseService(
        AssistantConversation $conversation,
        array $booking,
        string $body,
        string $locale,
    ): string {
        $ids = $this->integerList($booking['service_options'] ?? []);
        $services = Service::query()
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $index = $this->optionIndex($body, $services->count());

        if ($index === null) {
            return $locale === 'ar'
                ? 'اختار رقم خدمة صحيح من القائمة، أو اكتب "إلغاء" لإيقاف الحجز.'
                : 'Reply with a valid service number from the list, or type "cancel" to stop.';
        }

        $service = $services->values()->get($index - 1);

        if (!$service instanceof Service) {
            return $locale === 'ar'
                ? 'الخدمة المختارة لم تعد متاحة. اكتب "حجز جديد" لعرض الخدمات الحالية.'
                : 'That service is no longer available. Type "new booking" to see the current services.';
        }

        $booking['service_id'] = $service->getKey();
        $assigned = $service->staff()->exists();
        $staff = $service->staff()
            ->where('status', StaffStatus::Active->value)
            ->orderBy('staff_profiles.id')
            ->get();

        if ($assigned && $staff->isEmpty()) {
            $this->reset($conversation);

            return $locale === 'ar'
                ? 'الخدمة دي مفيش لها مقدم خدمة متاح حاليًا. اختار خدمة تانية أو تواصل مع النشاط.'
                : 'This service has no active provider assigned right now. Choose another service or contact the business.';
        }

        if ($staff->count() > 1) {
            $booking['staff_options'] = $staff->modelKeys();
            $this->move($conversation, AssistantConversationStep::ChooseStaff, $booking);

            $lines = $staff->values()->map(
                fn (StaffProfile $member, int $position): string => sprintf('%d) %s', $position + 1, $member->display_name),
            )->all();

            array_unshift(
                $lines,
                $locale === 'ar'
                    ? '0) أي مقدم خدمة متاح'
                    : '0) Any available provider',
            );

            return ($locale === 'ar'
                ? "تحب تحجز مع مين؟ اختار رقم مقدم الخدمة:\n"
                : "Who would you like to book with? Choose a provider number:\n")
                .implode("\n", $lines);
        }

        $booking['staff_id'] = $staff->first()?->getKey();

        return $this->askForDate($conversation, $booking, $locale);
    }

    /**
     * @param  array<string, mixed>  $booking
     */
    private function chooseStaff(
        AssistantConversation $conversation,
        array $booking,
        string $body,
        string $locale,
    ): string {
        $ids = $this->integerList($booking['staff_options'] ?? []);
        $staff = StaffProfile::query()
            ->whereIn('id', $ids)
            ->where('status', StaffStatus::Active->value)
            ->orderBy('id')
            ->get();

        $normalized = $this->normalizer->normalize($body);
        $index = $normalized === '0' ? 0 : $this->optionIndex($body, $staff->count());

        if ($index === null) {
            return $locale === 'ar'
                ? 'اختار رقم مقدم الخدمة من القائمة، أو اكتب 0 لاختيار أي مقدم خدمة متاح.'
                : 'Choose a provider number from the list, or reply with 0 for any available provider.';
        }

        $booking['staff_id'] = $index === 0
            ? null
            : $staff->values()->get($index - 1)?->getKey();

        return $this->askForDate($conversation, $booking, $locale);
    }

    /**
     * @param  array<string, mixed>  $booking
     */
    private function chooseDate(
        AssistantConversation $conversation,
        array $booking,
        string $body,
        string $locale,
    ): string {
        $timezone = $this->timezone();
        $date = $this->parseDate($body, $timezone);

        if ($date === null) {
            return $locale === 'ar'
                ? 'اكتب التاريخ بالشكل ده: 2026-12-15 أو 15/12/2026.'
                : 'Enter the date as YYYY-MM-DD or DD/MM/YYYY.';
        }

        if ($date->lessThan(CarbonImmutable::now($timezone)->startOfDay())) {
            return $locale === 'ar'
                ? 'اختار تاريخًا من بكرة أو بعده، لأننا مش بنقدر نسجل مواعيد في الماضي أو اليوم بعد بدايته.'
                : 'Choose a future date. Past dates and dates that have already started cannot be booked.';
        }

        $booking['date'] = $date->toDateString();

        return $this->showSlots($conversation, $booking, $locale);
    }

    /**
     * @param  array<string, mixed>  $booking
     */
    private function chooseSlot(
        AssistantConversation $conversation,
        array $booking,
        string $body,
        string $locale,
    ): string {
        $options = is_array($booking['slot_options'] ?? null)
            ? array_values(array_filter($booking['slot_options'], 'is_string'))
            : [];
        $index = $this->optionIndex($body, count($options));

        if ($index === null) {
            return $locale === 'ar'
                ? 'اختار رقم ميعاد صحيح من القائمة، أو اكتب "إلغاء" لإيقاف الحجز.'
                : 'Reply with a valid time number from the list, or type "cancel" to stop.';
        }

        $booking['slot_time'] = $options[$index - 1];
        unset($booking['slot_options']);
        $booking['awaiting_detail'] = 'name';
        $this->move($conversation, AssistantConversationStep::CollectCustomerDetails, $booking);

        return $locale === 'ar'
            ? 'تمام. ابعتلي اسمك اللي تحب نسجل بيه الحجز.'
            : 'Great. Send the name you would like us to use for the booking.';
    }

    /**
     * @param  array<string, mixed>  $booking
     */
    private function collectCustomerDetails(
        AssistantConversation $conversation,
        array $booking,
        string $body,
        string $locale,
    ): string {
        $awaiting = (string) ($booking['awaiting_detail'] ?? 'name');

        if ($awaiting === 'name') {
            $name = trim($body);

            if (Str::length($name) < 2 || Str::length($name) > 160) {
                return $locale === 'ar'
                    ? 'اكتب اسمًا من حرفين إلى 160 حرفًا عشان نسجل الحجز بشكل صحيح.'
                    : 'Please enter a name between 2 and 160 characters.';
            }

            $booking['customer_name'] = $name;
            $tenant = $this->currentTenant->get();
            $requiresEmail = (bool) data_get($tenant?->profile, 'booking_settings.customer_email_required', false);

            if ($requiresEmail) {
                $booking['awaiting_detail'] = 'email';
                $this->move($conversation, AssistantConversationStep::CollectCustomerDetails, $booking);

                return $locale === 'ar'
                    ? 'محتاجين كمان بريدك الإلكتروني لاستكمال تسجيل الحجز. ابعتهولي من فضلك.'
                    : 'We also need your email address to complete this booking. Please send it.';
            }
        } elseif ($awaiting === 'email') {
            $email = strtolower(trim($body));

            if (Str::length($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                return $locale === 'ar'
                    ? 'البريد الإلكتروني مش واضح. ابعتهولي بصيغة صحيحة زي name@example.com.'
                    : 'That email address does not look valid. Please use a format like name@example.com.';
            }

            $booking['customer_email'] = $email;
        }

        $booking['awaiting_detail'] = null;
        $this->move($conversation, AssistantConversationStep::AwaitConfirmation, $booking);

        return $this->confirmationPrompt($booking, $locale);
    }

    /**
     * @param  array<string, mixed>  $booking
     */
    private function confirm(
        AssistantConversation $conversation,
        array $booking,
        string $normalized,
        string $locale,
    ): string {
        if (in_array($normalized, ['الغاء', 'الغاء الحجز', 'cancel', 'stop'], true)) {
            $this->reset($conversation);

            return $locale === 'ar'
                ? 'تم إلغاء خطوات الحجز. تقدر تبدأ من جديد في أي وقت.'
                : 'The booking steps have been cancelled. You can start again whenever you are ready.';
        }

        if (!in_array($normalized, ['تأكيد', 'اكد', 'موافق', 'نعم', 'تمام', 'yes', 'confirm', 'confirm booking'], true)) {
            return $this->confirmationPrompt($booking, $locale);
        }

        $tenant = $this->currentTenant->get();
        $service = Service::query()
            ->where('is_active', true)
            ->find((int) ($booking['service_id'] ?? 0));

        if ($tenant === null || $service === null) {
            $this->reset($conversation);

            return $locale === 'ar'
                ? 'الخدمة دي مبقتش متاحة. اكتب "حجز جديد" عشان نبدأ من القائمة الحالية.'
                : 'That service is no longer available. Type "new booking" to start with the current service list.';
        }

        $recipient = $conversation->external_contact_id;

        if (!is_string($recipient) || !preg_match('/^[0-9]{5,20}$/', $recipient)) {
            $this->reset($conversation);

            return $this->bookingPageMessage($conversation, $locale);
        }

        $staffId = isset($booking['staff_id']) ? (int) $booking['staff_id'] : null;
        $staff = $staffId === null
            ? null
            : StaffProfile::query()
                ->where('status', StaffStatus::Active->value)
                ->find($staffId);

        if ($staffId !== null && $staff === null) {
            $this->reset($conversation);

            return $locale === 'ar'
                ? 'مقدم الخدمة المختار مبقاش متاح. اكتب "حجز جديد" عشان نختار من القائمة الحالية.'
                : 'The selected provider is no longer available. Type "new booking" to choose from the current list.';
        }

        $timezone = $this->timezone();

        try {
            $startsAt = CarbonImmutable::createFromFormat(
                '!Y-m-d H:i',
                (string) ($booking['date'] ?? '').' '.(string) ($booking['slot_time'] ?? ''),
                $timezone,
            );

            if (!$startsAt instanceof CarbonImmutable) {
                throw new RuntimeException('The selected booking time is invalid.');
            }

            $created = $this->createBooking->handle(
                $service,
                (string) ($booking['customer_name'] ?? ''),
                $recipient,
                is_string($booking['customer_email'] ?? null) ? $booking['customer_email'] : null,
                $startsAt,
                $staff,
                paymentMethod: 'cash',
            );
        } catch (RuntimeException|LogicException) {
            $booking['slot_time'] = null;
            unset($booking['slot_options']);

            $this->move($conversation, AssistantConversationStep::ChooseDate, $booking);

            return $locale === 'ar'
                ? 'الموعد ده مبقاش متاح أو تعذر تسجيل الطلب. اختار تاريخًا تاني، وأنا هراجع المواعيد الحالية من جديد.'
                : 'That time is no longer available or the booking could not be saved. Choose another date and I will check current availability again.';
        }

        $bookingState = [
            'booking_reference' => $created->booking_reference,
            'service_name' => $this->localized($service->name, $locale),
            'date' => $created->starts_at->setTimezone($timezone)->format('Y-m-d'),
            'time' => $created->starts_at->setTimezone($timezone)->format('H:i'),
        ];
        $this->move($conversation, AssistantConversationStep::Completed, $bookingState);

        return $locale === 'ar'
            ? sprintf(
                "تم استلام طلب الحجز بنجاح.\nرقم الطلب: %s\nالخدمة: %s\nالموعد المطلوب: %s الساعة %s\nالحالة: في انتظار تأكيد النشاط.",
                $created->booking_reference,
                $bookingState['service_name'],
                $bookingState['date'],
                $bookingState['time'],
            )
            : sprintf(
                "Your booking request has been received.\nReference: %s\nService: %s\nRequested appointment: %s at %s\nStatus: awaiting business confirmation.",
                $created->booking_reference,
                $bookingState['service_name'],
                $bookingState['date'],
                $bookingState['time'],
            );
    }

    /**
     * @param  array<string, mixed>  $booking
     */
    private function showSlots(
        AssistantConversation $conversation,
        array $booking,
        string $locale,
    ): string {
        $service = Service::query()
            ->where('is_active', true)
            ->find((int) ($booking['service_id'] ?? 0));

        if ($service === null) {
            $this->reset($conversation);

            return $locale === 'ar'
                ? 'الخدمة دي مبقتش متاحة. اكتب "حجز جديد" لعرض الخدمات الحالية.'
                : 'That service is no longer available. Type "new booking" to see the current services.';
        }

        $staffId = isset($booking['staff_id']) ? (int) $booking['staff_id'] : null;
        $staff = $staffId === null
            ? null
            : StaffProfile::query()
                ->where('status', StaffStatus::Active->value)
                ->find($staffId);

        if ($staffId !== null && $staff === null) {
            $this->reset($conversation);

            return $locale === 'ar'
                ? 'مقدم الخدمة المختار مبقاش متاح. اكتب "حجز جديد" لبدء الاختيار من جديد.'
                : 'The selected provider is no longer available. Type "new booking" to start the selection again.';
        }

        $timezone = $this->timezone();

        try {
            $slots = $this->availability->slots(
                $service,
                CarbonImmutable::parse((string) $booking['date'], $timezone),
                $staff,
            );
        } catch (LogicException) {
            $slots = [];
        }

        $times = collect($slots)
            ->map(fn (array $slot): string => $slot['start']->format('H:i'))
            ->unique()
            ->take(8)
            ->values()
            ->all();

        if ($times === []) {
            unset($booking['slot_options'], $booking['slot_time']);
            $this->move($conversation, AssistantConversationStep::ChooseDate, $booking);

            return $locale === 'ar'
                ? 'مفيش مواعيد متاحة في التاريخ ده. جرّب تاريخ تاني بصيغة 2026-12-15.'
                : 'There are no available times on that date. Try another date in YYYY-MM-DD format.';
        }

        $booking['slot_options'] = $times;
        $this->move($conversation, AssistantConversationStep::ChooseSlot, $booking);

        $lines = collect($times)
            ->map(fn (string $time, int $index): string => sprintf('%d) %s', $index + 1, $time))
            ->all();

        return ($locale === 'ar'
            ? sprintf("المواعيد المتاحة يوم %s هي:\n", $booking['date'])
            : sprintf("Available times on %s:\n", $booking['date']))
            .implode("\n", $lines)
            ."\n"
            .($locale === 'ar' ? 'اختار رقم الميعاد المناسب ليك.' : 'Reply with the number of the time you prefer.');
    }

    /**
     * @param  array<string, mixed>  $booking
     */
    private function askForDate(
        AssistantConversation $conversation,
        array $booking,
        string $locale,
    ): string {
        $this->move($conversation, AssistantConversationStep::ChooseDate, $booking);

        return $locale === 'ar'
            ? 'اختار التاريخ اللي يناسبك واكتبه بالشكل ده: 2026-12-15 أو 15/12/2026.'
            : 'Choose your preferred date and enter it as YYYY-MM-DD or DD/MM/YYYY.';
    }

    /**
     * @param  array<string, mixed>  $booking
     */
    private function confirmationPrompt(array $booking, string $locale): string
    {
        $service = Service::query()->find((int) ($booking['service_id'] ?? 0));
        $staffName = null;

        if (isset($booking['staff_id'])) {
            $staffName = StaffProfile::query()->find((int) $booking['staff_id'])?->display_name;
        }

        $serviceName = $service instanceof Service
            ? $this->localized($service->name, $locale)
            : '';

        $summary = [
            $locale === 'ar' ? 'تفاصيل طلب الحجز:' : 'Booking request details:',
            ($locale === 'ar' ? 'الخدمة: ' : 'Service: ').$serviceName,
            ($locale === 'ar' ? 'التاريخ: ' : 'Date: ').(string) ($booking['date'] ?? ''),
            ($locale === 'ar' ? 'الوقت: ' : 'Time: ').(string) ($booking['slot_time'] ?? ''),
        ];

        if (filled($staffName)) {
            $summary[] = ($locale === 'ar' ? 'مقدم الخدمة: ' : 'Provider: ').$staffName;
        }

        $summary[] = ($locale === 'ar' ? 'الاسم: ' : 'Name: ').(string) ($booking['customer_name'] ?? '');

        $summary[] = $locale === 'ar'
            ? 'رد بكلمة "تأكيد" لإنشاء طلب الحجز، أو "إلغاء" للتراجع.'
            : 'Reply "confirm" to create the booking request, or "cancel" to stop.';

        return implode("\n", $summary);
    }

    /**
     * @param  array<string, mixed>  $booking
     */
    private function move(
        AssistantConversation $conversation,
        AssistantConversationStep $step,
        array $booking,
    ): void {
        $state = $conversation->state ?? [];
        $state['booking_flow'] = $booking;

        $conversation->forceFill([
            'current_step' => $step,
            'state' => $state,
        ])->save();
    }

    private function reset(AssistantConversation $conversation): void
    {
        $state = $conversation->state ?? [];
        unset($state['booking_flow']);

        $conversation->forceFill([
            'current_step' => AssistantConversationStep::Welcome,
            'state' => $state,
        ])->save();
    }

    private function bookingPageMessage(AssistantConversation $conversation, string $locale): string
    {
        $tenant = $this->currentTenant->get();
        $url = $tenant === null
            ? null
            : route('public.booking.canonical.show', [
                'tenant' => $tenant->slug,
                'locale' => $locale,
            ]);

        return $locale === 'ar'
            ? "الحجز متاح من خلال صفحة الحجز الآمنة الخاصة بالنشاط. افتح الرابط لإكمال اختيار الموعد وطريقة الدفع:\n".$url
            : "Please use the business's secure booking page to choose a time and payment method:\n".$url;
    }

    private function parseDate(string $body, string $timezone): ?CarbonImmutable
    {
        $value = $this->normalizer->normalize($body);

        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value, $timezone);
            } catch (\Throwable) {
                $date = null;
            }

            if ($date instanceof CarbonImmutable && $date->format($format) === $value) {
                return $date->startOfDay();
            }
        }

        return null;
    }

    private function optionIndex(string $body, int $maximum): ?int
    {
        $value = $this->normalizer->normalize($body);

        if (!preg_match('/^[0-9]{1,2}$/', $value)) {
            return null;
        }

        $index = (int) $value;

        return $index >= 1 && $index <= $maximum ? $index : null;
    }

    /**
     * @param  mixed  $value
     * @return list<int>
     */
    private function integerList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map('intval', $value),
            static fn (int $id): bool => $id > 0,
        )));
    }

    private function timezone(): string
    {
        return (string) data_get(
            $this->currentTenant->get()?->profile,
            'timezone',
            config('app.timezone', 'UTC'),
        );
    }

    /**
     * @param  array<string, mixed>|null  $values
     */
    private function localized(?array $values, string $locale): string
    {
        $value = $values[$locale] ?? $values['en'] ?? $values['ar'] ?? null;

        return is_string($value) && trim($value) !== ''
            ? trim($value)
            : ($locale === 'ar' ? 'خدمة' : 'Service');
    }

    private function isNewBookingRequest(string $normalized): bool
    {
        return str_contains($normalized, 'حجز جديد')
            || str_contains($normalized, 'عايز احجز')
            || str_contains($normalized, 'محتاج احجز')
            || str_contains($normalized, 'احجز تاني')
            || str_contains($normalized, 'new booking')
            || str_contains($normalized, 'book again')
            || str_contains($normalized, 'book appointment');
    }

    private function isCancellation(string $normalized): bool
    {
        return in_array($normalized, ['الغاء', 'الغاء الحجز', 'cancel', 'stop'], true);
    }
}
