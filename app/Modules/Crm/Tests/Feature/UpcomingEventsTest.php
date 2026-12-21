<?php

namespace App\Modules\Crm\Tests\Feature;

use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use Carbon\Carbon;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UpcomingEventsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_rolling_windows_include_today_and_their_last_day_only(): void
    {
        $this->travelTo(Carbon::parse('2027-06-10'));

        foreach ([0, 5, 7, 8, 15, 16, 30, 31] as $offset) {
            $this->customerWithBirthday("Plus {$offset}", Carbon::parse('2027-06-10')->addDays($offset)->subYears(30));
        }

        $this->assertSame(['Plus 0'], $this->names('today'));
        $this->assertSame(['Plus 0', 'Plus 5', 'Plus 7'], $this->names('7days'));
        $this->assertSame(['Plus 0', 'Plus 5', 'Plus 7', 'Plus 8', 'Plus 15'], $this->names('15days'));
        $this->assertSame(['Plus 0', 'Plus 5', 'Plus 7', 'Plus 8', 'Plus 15', 'Plus 16', 'Plus 30'], $this->names('30days'));
    }

    public function test_window_crosses_the_year_end(): void
    {
        $this->travelTo(Carbon::parse('2027-12-28'));
        $this->customerWithBirthday('New Year Baby', Carbon::parse('1990-01-02'));
        $this->customerWithBirthday('Last Week', Carbon::parse('1990-12-20'));

        $this->assertSame(['New Year Baby'], $this->names('7days'));
        $this->assertSame(5, Customer::where('name', 'New Year Baby')->firstOrFail()->daysUntilEvent());
    }

    public function test_leap_day_birthday_is_found_on_first_of_march_in_other_years(): void
    {
        $this->travelTo(Carbon::parse('2027-02-26'));
        $this->customerWithBirthday('Leapling', Carbon::parse('2000-02-29'));

        $this->assertSame(['Leapling'], $this->names('7days'));
        $this->assertSame(3, Customer::where('name', 'Leapling')->firstOrFail()->daysUntilEvent());
    }

    public function test_this_month_includes_days_already_passed(): void
    {
        $this->travelTo(Carbon::parse('2027-06-20'));
        $this->customerWithBirthday('Early June', Carbon::parse('1985-06-02'));
        $this->customerWithBirthday('July', Carbon::parse('1985-07-02'));

        $this->assertSame(['Early June'], $this->names('this_month'));
    }

    public function test_anniversaries_use_their_own_date(): void
    {
        $this->travelTo(Carbon::parse('2027-06-10'));
        Customer::create(['customer_code' => 'C-ANN', 'name' => 'Married', 'phone' => '9100000001', 'group_tier' => 'standard', 'anniversary' => '2015-06-12', 'dob' => '1990-01-01']);

        $this->assertSame(['Married'], Customer::getUpcomingEvents('anniversary', '7days')->pluck('name')->all());
        $this->assertSame([], $this->names('7days'));
    }

    public function test_crm_page_counts_each_window_with_a_fixed_number_of_customer_queries(): void
    {
        $this->travelTo(Carbon::parse('2027-06-10'));

        foreach (range(1, 15) as $offset) {
            $this->customerWithBirthday("Guest {$offset}", Carbon::parse('2027-06-10')->addDays($offset * 2)->subYears(25));
        }

        $customerQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$customerQueries): void {
            if (str_contains($query->sql, 'from "customers"')) {
                $customerQueries++;
            }
        });

        $this->get(route('crm.index', ['window' => '15days', 'event_type' => 'birthday']))
            ->assertOk()
            ->assertSee('7 upcoming')
            ->assertSee('15 Days (7)')
            ->assertSee('1 Month (15)');

        $this->assertLessThanOrEqual(8, $customerQueries);
    }

    public function test_whatsapp_greeting_link_adds_91_to_indian_mobiles_and_keeps_other_country_codes(): void
    {
        $this->travelTo(Carbon::parse('2027-06-10'));
        Customer::create(['customer_code' => 'C-IN', 'name' => 'Indian Mobile', 'phone' => '9811122334', 'group_tier' => 'standard', 'dob' => '1990-06-10']);
        Customer::create(['customer_code' => 'C-UK', 'name' => 'UK Mobile', 'phone' => '+442079460958', 'group_tier' => 'standard', 'dob' => '1990-06-10']);

        $this->get(route('crm.index', ['window' => 'today', 'event_type' => 'birthday']))
            ->assertOk()
            ->assertSee('https://wa.me/919811122334?text=', false)
            ->assertSee('https://wa.me/442079460958?text=', false)
            ->assertDontSee('https://wa.me/9811122334?text=', false);
    }

    public function test_unknown_or_malformed_window_falls_back_to_seven_days(): void
    {
        $this->get('/customers?window=forever&event_type=party')->assertOk();
        $this->get('/customers?window[]=x&event_type[]=y&search[]=z&tier[]=a')->assertOk();
    }

    public function test_search_keeps_the_tier_filter(): void
    {
        $this->travelTo(Carbon::parse('2027-03-10'));

        $this->get(route('crm.index', ['tier' => 'gold', 'search' => '9820']))
            ->assertOk()
            ->assertSee('Rohan Mehta')
            ->assertDontSee('Priya Singhania');
    }

    private function customerWithBirthday(string $name, Carbon $dob): Customer
    {
        return Customer::create([
            'customer_code' => 'C-'.md5($name),
            'name' => $name,
            'phone' => (string) random_int(6000000000, 9999999999),
            'group_tier' => 'standard',
            'dob' => $dob->toDateString(),
        ]);
    }

    /**
     * @return list<string>
     */
    private function names(string $window): array
    {
        return Customer::getUpcomingEvents('birthday', $window)
            ->pluck('name')
            ->filter(fn (string $name): bool => ! in_array($name, ['Priya Singhania', 'Rohan Mehta'], true))
            ->values()
            ->all();
    }
}
