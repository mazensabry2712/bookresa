<?php

namespace Database\Seeders;

use App\Domain\Business\Models\BusinessType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class BusinessTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            'clinic' => ['Clinic', 'عيادة'],
            'dental-clinic' => ['Dental Clinic', 'عيادة أسنان'],
            'beauty-salon' => ['Beauty Salon', 'صالون تجميل'],
            'barber' => ['Barber', 'حلاق'],
            'gym' => ['Gym', 'جيم'],
            'fitness-studio' => ['Fitness Studio', 'استوديو لياقة'],
            'training-center' => ['Training Center', 'مركز تدريب'],
            'tutor' => ['Tutor', 'مدرس'],
            'consultant' => ['Consultant', 'استشاري'],
            'photography' => ['Photography', 'تصوير'],
            'repair-service' => ['Repair Service', 'خدمات صيانة'],
            'agency' => ['Agency', 'وكالة'],
            'physiotherapy-center' => ['Physiotherapy Center', 'مركز علاج طبيعي'],
            'veterinary-clinic' => ['Veterinary Clinic', 'عيادة بيطرية'],
            'spa-wellness' => ['Spa & Wellness', 'سبا وعافية'],
            'nutrition-dietetics' => ['Nutrition & Dietetics', 'تغذية وحميات'],
            'automotive-service' => ['Automotive Service', 'مركز خدمات سيارات'],
            'home-services' => ['Home Services', 'خدمات منزلية'],
        ];

        $defaults = [
            'appointments',
            'calendar',
            'customers',
            'services',
            'staff',
            'notifications',
        ];

        foreach ($types as $slug => [$en, $ar]) {
            $businessType = BusinessType::query()->firstOrNew(['slug' => $slug]);
            $isNewBusinessType = !$businessType->exists;

            $businessType->fill([
                'name' => ['en' => $en, 'ar' => $ar],
                'default_modules' => $defaults,
            ]);

            // Preserve an intentional Super Admin deactivation when reseeding.
            if ($isNewBusinessType) {
                $businessType->is_active = true;
            }

            $businessType->save();
        }

        Cache::forget('bookresa:business-types:active:v2');
    }
}
