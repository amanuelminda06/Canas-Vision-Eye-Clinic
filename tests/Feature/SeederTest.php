<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MessageTemplate;
use App\Models\Service;
use App\Models\Setting;
use App\Models\SiteContent;
use App\Models\Staff;
use App\Models\User;
use App\Support\PublicSite\Content;
use App\Support\PublicSite\PublicQueries;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Production seed (database/seeders/DatabaseSeeder.php): the settings, the
 * doctor staff row, the six services, the message templates, the public-site
 * content and the three env accounts — idempotent, and NEVER any demo
 * patients/sales/appointments. Invalid env values fail fast without echoing.
 */
class SeederTest extends TestCase
{
    use RefreshDatabase;

    /** The 17 settings keys the seed must create. */
    private const SETTINGS_KEYS = [
        'clinic_name', 'currency', 'timezone', 'working_hours',
        'reminder_send_time', 'reminder_send_by_offset_minutes',
        'followup_lead_days', 'recall_months', 'review_link', 'sms_mode',
        'reception_can_send_campaigns', 'campaign_max_recipients',
        'digest_enabled', 'digest_email', 'default_language',
        'group_sms_allow_for_filtered', 'group_sms_max_recipients',
        'patient_id_photos_enabled', 'patient_sick_leave_enabled',
    ];

    public function test_it_creates_exactly_the_expected_settings_keys(): void
    {
        $this->seed(DatabaseSeeder::class);

        $keys = Setting::pluck('key')->all();
        sort($keys);
        $expected = self::SETTINGS_KEYS;
        sort($expected);

        $this->assertSame($expected, $keys);
    }

    public function test_the_default_settings_carry_their_legacy_values(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame('Canas Vision Eye Clinic', Setting::find('clinic_name')->value);
        $this->assertSame('ETB', Setting::find('currency')->value);
        $this->assertSame('Africa/Addis_Ababa', Setting::find('timezone')->value);
        $this->assertSame('MANUAL_LINK', Setting::find('sms_mode')->value);
        $this->assertFalse(Setting::find('reception_can_send_campaigns')->value);
        $this->assertSame(300, Setting::find('campaign_max_recipients')->value);
        $this->assertSame('en', Setting::find('default_language')->value);
        $this->assertFalse(Setting::find('group_sms_allow_for_filtered')->value);
        $this->assertSame(15, Setting::find('group_sms_max_recipients')->value);
        // The opt-in features are OFF by default.
        $this->assertFalse(Setting::find('patient_id_photos_enabled')->value);
        $this->assertFalse(Setting::find('patient_sick_leave_enabled')->value);
    }

    public function test_the_working_hours_default_closes_sunday(): void
    {
        $this->seed(DatabaseSeeder::class);

        $hours = Setting::find('working_hours')->value;
        $this->assertTrue($hours['sun']['closed']);
        $this->assertFalse($hours['mon']['closed']);
        $this->assertSame('08:00', $hours['mon']['open']);
        $this->assertSame('17:00', $hours['mon']['close']);
        $this->assertSame('12:00', $hours['sat']['close']);
    }

    public function test_it_seeds_the_doctor_staff_row(): void
    {
        $this->seed(DatabaseSeeder::class);

        $doctor = Staff::find('staff-doctor-1');
        $this->assertNotNull($doctor);
        $this->assertSame('Dr. Abebe Kebede', $doctor->full_name);
        $this->assertTrue($doctor->is_doctor);
        $this->assertSame('Ophthalmology', $doctor->specialty);
        $this->assertTrue($doctor->show_on_website);
    }

    public function test_it_seeds_the_three_env_accounts_with_their_roles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@example.test')->sole();
        $reception = User::where('email', 'reception@example.test')->sole();
        $staff = User::where('email', 'staff@example.test')->sole();

        $this->assertSame('OWNER', $owner->role);
        $this->assertSame('RECEPTION', $reception->role);
        $this->assertSame('STAFF', $staff->role);
    }

    public function test_the_seeded_accounts_can_verify_their_env_passwords(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@example.test')->sole();
        $reception = User::where('email', 'reception@example.test')->sole();
        $staff = User::where('email', 'staff@example.test')->sole();

        $this->assertTrue(Hash::check('ClinicAdminPass2024!', $owner->password));
        $this->assertTrue(Hash::check('FrontDeskPass2024!', $reception->password));
        $this->assertTrue(Hash::check('DoctorAccessPass2024!', $staff->password));
    }

    public function test_the_seeded_accounts_are_active_and_not_forced_to_change_password(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (User::all() as $user) {
            $this->assertTrue($user->active);
            $this->assertFalse($user->must_change_password);
            $this->assertSame(0, $user->failed_login_count);
            $this->assertNull($user->locked_until);
        }
    }

    public function test_the_staff_account_is_linked_to_the_doctor_row(): void
    {
        $this->seed(DatabaseSeeder::class);

        $staff = User::where('email', 'staff@example.test')->sole();
        $this->assertSame('staff-doctor-1', $staff->staff_id);
    }

    public function test_the_seed_creates_no_demo_patients_or_financial_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Production seed must never fabricate clinical/financial records.
        foreach (['patients', 'sales', 'sale_lines', 'appointments', 'message_tasks'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), "{$table} must stay empty after the production seed.");
        }
    }

    public function test_it_seeds_the_six_real_services(): void
    {
        $this->seed(DatabaseSeeder::class);

        $services = Service::query()->orderBy('display_order')->get();

        $this->assertCount(6, $services);

        $this->assertSame('General Eye Care', $services[0]->name_en);
        $this->assertSame('300.00', $services[0]->current_price);
        $this->assertSame('consultation', $services[0]->category);

        $this->assertSame('Eye Examination for Glasses (Modern Equipment)', $services[1]->name_en);
        $this->assertSame('Glasses Making and Sales', $services[2]->name_en);
        $this->assertSame('Special Eye Exam and Follow-up for Diabetes and Blood Pressure Patients', $services[3]->name_en);
        $this->assertSame("Children's Eye Exam and Treatment", $services[4]->name_en);
        $this->assertSame('Minor Eye Surgery', $services[5]->name_en);
        $this->assertSame('5000.00', $services[5]->current_price);

        foreach ($services as $service) {
            $this->assertTrue((bool) $service->active);
            $this->assertTrue((bool) $service->is_public);
            $this->assertNotNull($service->name_am);

            // Every service card on the website carries a bundled photo, so a
            // fresh database never renders an empty image box.
            $this->assertNotNull($service->image_url);
            $this->assertFileExists(public_path(ltrim((string) $service->image_url, '/')));
        }
    }

    public function test_reseeding_the_services_preserves_the_clinic_price(): void
    {
        $this->seed(DatabaseSeeder::class);

        $service = Service::query()->where('name_en', 'General Eye Care')->firstOrFail();
        $service->forceFill(['current_price' => '450.00', 'active' => false])->save();

        $this->seed(DatabaseSeeder::class);

        $service->refresh();

        $this->assertSame('450.00', $service->current_price);
        $this->assertFalse((bool) $service->active);
        $this->assertSame(6, Service::query()->count());
    }

    public function test_reseeding_is_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(count(self::SETTINGS_KEYS), Setting::count());
        $this->assertSame(3, User::count());
        $this->assertSame(1, Staff::count());
    }

    public function test_it_seeds_every_public_site_content_key(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(count(Content::CONTENT_KEYS), SiteContent::query()->count());

        foreach (Content::CONTENT_KEYS as $key) {
            $row = SiteContent::find($key);

            $this->assertNotNull($row, "Missing site content key: {$key}");
            $this->assertSame(Content::DEFAULT_CONTENT[$key]['en'], (string) $row->value_en);
            $this->assertSame(Content::DEFAULT_CONTENT[$key]['am'], (string) $row->value_am);
        }
    }

    public function test_the_seeded_site_content_includes_the_faq_testimonials_and_announcements(): void
    {
        $this->seed(DatabaseSeeder::class);

        $content = PublicQueries::getSiteContent();

        $faq = Content::parseItems($content['faq_items']['en'], [Content::class, 'isFaqItem']);
        $testimonials = Content::parseItems($content['testimonials_items']['en'], [Content::class, 'isTestimonialItem']);
        $announcements = Content::parseItems($content['announcements_items']['en'], [Content::class, 'isAnnouncementItem']);

        $this->assertCount(3, $faq);
        $this->assertCount(2, $testimonials);
        $this->assertCount(1, $announcements);
        $this->assertSame('Do I need an appointment?', $faq[0]['question']);
    }

    public function test_reseeding_does_not_overwrite_admin_edited_site_content(): void
    {
        $this->seed(DatabaseSeeder::class);

        SiteContent::find('hero_title')->forceFill(['value_en' => 'Clinic-edited headline'])->save();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame('Clinic-edited headline', (string) SiteContent::find('hero_title')->value_en);
    }

    public function test_reseeding_does_not_overwrite_admin_edited_settings(): void
    {
        $this->seed(DatabaseSeeder::class);

        Setting::find('clinic_name')->forceFill(['value' => 'My Clinic'])->save();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame('My Clinic', Setting::find('clinic_name')->value);
    }

    public function test_an_invalid_owner_email_fails_fast(): void
    {
        $this->assertSeederRejectsInvalidEnv('OWNER_EMAIL', 'not-an-email', 'OWNER_EMAIL must be a valid email address.');
    }

    public function test_a_too_short_seed_password_fails_fast(): void
    {
        $this->assertSeederRejectsInvalidEnv('STAFF_PASSWORD', 'short', 'STAFF_PASSWORD must be at least 10 characters.');
    }

    public function test_a_common_seed_password_fails_fast(): void
    {
        $this->assertSeederRejectsInvalidEnv('STAFF_PASSWORD', 'password123', 'STAFF_PASSWORD must not be a common password.');
    }

    public function test_a_bad_env_leaves_nothing_half_seeded(): void
    {
        $hadServer = array_key_exists('OWNER_PASSWORD', $_SERVER);
        $hadEnv = array_key_exists('OWNER_PASSWORD', $_ENV);
        $prevServer = $_SERVER['OWNER_PASSWORD'] ?? null;
        $prevEnv = $_ENV['OWNER_PASSWORD'] ?? null;

        $_SERVER['OWNER_PASSWORD'] = '';
        $_ENV['OWNER_PASSWORD'] = '';

        try {
            (new DatabaseSeeder)->run();
            $this->fail('The seeder must reject the empty password.');
        } catch (\RuntimeException) {
            // The credentials are checked BEFORE anything is written.
            $this->assertSame(0, Setting::count());
            $this->assertSame(0, Staff::count());
            $this->assertSame(0, Service::count());
            $this->assertSame(0, User::count());
            $this->assertSame(0, MessageTemplate::count());
        } finally {
            if ($hadServer) {
                $_SERVER['OWNER_PASSWORD'] = $prevServer;
            } else {
                unset($_SERVER['OWNER_PASSWORD']);
            }

            if ($hadEnv) {
                $_ENV['OWNER_PASSWORD'] = $prevEnv;
            } else {
                unset($_ENV['OWNER_PASSWORD']);
            }
        }
    }

    /**
     * Run the seeder with one env value overridden and assert it throws without
     * leaking the value. env() honours $_SERVER/$_ENV (putenv alone does not),
     * so both are set and restored.
     *
     * The seeder validates all three accounts, so we must provide valid passwords
     * for the other two accounts when testing one.
     */
    private function assertSeederRejectsInvalidEnv(string $key, string $value, string $expectedMessage): void
    {
        // Valid passwords for the other accounts (must not contain personal info, min 10 chars, not common)
        $validPasswords = [
            'OWNER_PASSWORD' => 'ClinicAdminPass2024!',
            'RECEPTION_PASSWORD' => 'FrontDeskPass2024!',
            'STAFF_PASSWORD' => 'DoctorAccessPass2024!',
        ];

        // All keys that the seeder reads (emails + passwords)
        $allKeys = [
            'OWNER_EMAIL', 'OWNER_PASSWORD',
            'RECEPTION_EMAIL', 'RECEPTION_PASSWORD',
            'STAFF_EMAIL', 'STAFF_PASSWORD',
        ];

        // Save original values for all keys
        $originalServer = [];
        $originalEnv = [];
        $hadServer = [];
        $hadEnv = [];

        foreach ($allKeys as $k) {
            $hadServer[$k] = array_key_exists($k, $_SERVER);
            $hadEnv[$k] = array_key_exists($k, $_ENV);
            $originalServer[$k] = $_SERVER[$k] ?? null;
            $originalEnv[$k] = $_ENV[$k] ?? null;
        }

        // Set the test value for the key being tested, valid values for others
        foreach ($allKeys as $k) {
            if ($k === $key) {
                $testValue = $value;
            } elseif (isset($validPasswords[$k])) {
                $testValue = $validPasswords[$k];
            } else {
                // For email keys other than the one being tested, keep original (from phpunit.xml)
                $testValue = $originalEnv[$k] ?? $originalServer[$k] ?? '';
            }
            $_SERVER[$k] = $testValue;
            $_ENV[$k] = $testValue;
        }

        $threw = false;
        $message = '';

        try {
            (new DatabaseSeeder)->run();
        } catch (\RuntimeException $e) {
            $threw = true;
            $message = $e->getMessage();
        } finally {
            // Restore all original values
            foreach ($allKeys as $k) {
                if ($hadServer[$k]) {
                    $_SERVER[$k] = $originalServer[$k];
                } else {
                    unset($_SERVER[$k]);
                }

                if ($hadEnv[$k]) {
                    $_ENV[$k] = $originalEnv[$k];
                } else {
                    unset($_ENV[$k]);
                }
            }
        }

        $this->assertTrue($threw, 'The seeder must reject the invalid env value.');
        $this->assertSame($expectedMessage, $message);
    }
}
