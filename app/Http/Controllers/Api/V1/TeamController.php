<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\Hub\LeadController as WebLeads;
use App\Http\Controllers\Web\Hub\MarketerController as WebMarketer;
use App\Models\Hub\BusinessReferral;
use App\Models\Hub\Marketer;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The Hub's marketing team on the app: the marketer account, referrals (with the commission the
 * website's MarketerController works out) and leads (the website's LeadController rules).
 *
 *   GET  /team/marketer                     my marketer account (null when I'm not one)
 *   POST /team/marketer                     join the marketing team
 *   PUT  /team/marketer                     edit my marketer details
 *   GET  /team/referrals?show=              stats, totals and my referrals (all|week|pending|active)
 *   GET  /team/referrals/{id}               one referral with its first three months
 *   GET  /team/leads?status=                my leads and the count per status
 *   GET  /team/leads/options                markets and counties for the form
 *   GET  /team/places/towns/{county}        towns in a county
 *   GET  /team/places/areas/{town}          areas in a town
 *   POST /team/leads                        add a lead
 *   GET  /team/leads/{id}                   one lead
 */
class TeamController extends ApiController
{
    private const PHONE = '/^(\+?254|0)(7|1)\d{8}$/';

    /* ------------------------------------------------------------------ marketer */

    public function marketer()
    {
        $m = $this->me();

        return $this->ok([
            'account' => $this->customer()->account ?? null,
            'marketer' => $m ? $this->marketerData($m) : null,
        ]);
    }

    /** MarketerController::storeMarketer, with the edit form's phone rules */
    public function join(Request $request)
    {
        $customer = $this->customer();
        if ($this->me()) {
            return $this->fail('You are already registered as a marketer.', 409, 'already_marketer');
        }
        $data = $this->validated($request);

        do {
            $code = 'M' . strtoupper(Str::random(7));
        } while (Marketer::where('referral_code', $code)->exists());

        $m = Marketer::create([
            'customer_id' => $customer->id,
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'],
            'gender' => $data['gender'] ?? null,
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'mpesa_number' => $data['mpesa_number'],
            'referral_code' => $code,
            'discount_percentage' => 10,
            'status' => 'active',
        ]);
        $m->update(['url_link' => 'https://business.smartmarket.co.ke/account/register?ref=' . $m->referral_code]);

        return $this->ok(['marketer' => $this->marketerData($m->fresh()), 'message' => 'Marketing account created successfully.'], [], 201);
    }

    /** MarketerController::updateMarketer */
    public function update(Request $request)
    {
        $m = $this->me();
        if (!$m) {
            return $this->fail('You don’t have a marketer account yet.', 404, 'not_marketer');
        }
        $m->fill($this->validated($request));
        $changed = $m->isDirty();
        $m->save();

        return $this->ok([
            'marketer' => $this->marketerData($m->fresh()),
            'message' => $changed ? 'Your marketer details have been updated.' : 'Nothing to update, your details are already up to date.',
        ]);
    }

    private function validated(Request $request): array
    {
        $clean = fn ($v) => $v === null ? null : preg_replace('/(?!^\+)[^\d]/', '', trim((string) $v));
        $request->merge([
            'phone' => $clean($request->input('phone', $request->input('phone_number'))),
            'mpesa_number' => $clean($request->input('mpesa_number')),
        ]);

        return $request->validate([
            'name' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9 ]+$/'],
            'phone' => ['required', 'string', 'regex:' . self::PHONE],
            'email' => ['required', 'email', 'max:255'],
            'gender' => ['nullable', 'in:Male,Female'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:' . now()->subYears(15)->toDateString()],
            'mpesa_number' => ['required', 'string', 'regex:' . self::PHONE],
        ], [
            'name.regex' => 'Your name can only have letters, numbers and spaces.',
            'phone.regex' => 'Enter a valid Kenyan phone number, like 0712 345 678.',
            'mpesa_number.regex' => 'Enter a valid M-Pesa number, like 0712 345 678.',
            'date_of_birth.before_or_equal' => 'You need to be at least 15 years old.',
        ]);
    }

    private function marketerData(Marketer $m): array
    {
        $url = (string) ($m->url_link ?? '');

        return [
            'id' => (int) $m->id,
            'name' => $m->name,
            'phone' => $m->phone,
            'email' => $m->email,
            'gender' => $m->gender,
            'date_of_birth' => $m->date_of_birth ? \Illuminate\Support\Carbon::parse($m->date_of_birth)->toDateString() : null,
            'mpesa_number' => $m->mpesa_number,
            'referral_code' => $m->referral_code,
            'url_link' => $url === '' ? null : (Str::startsWith($url, ['http://', 'https://']) ? $url : 'https://' . $url),
            'status' => $m->status,
        ];
    }

    /* ------------------------------------------------------------------ referrals */

    public function referrals(Request $request)
    {
        $m = $this->me();
        $rate = (float) config('smartmarket.marketer_commission_percent', 30);
        $web = app(WebMarketer::class);
        $all = $m ? $web->referralsWithCommission($m) : collect();
        $show = in_array($request->query('show'), ['week', 'pending', 'active'], true) ? $request->query('show') : 'all';
        $list = match ($show) {
            'week' => $all->filter(fn ($r) => $r->created_at && $r->created_at->gte(now()->startOfWeek()))->values(),
            'pending' => $all->reject(fn ($r) => $r->is_active)->values(),
            'active' => $all->filter(fn ($r) => $r->is_active)->values(),
            default => $all,
        };

        return $this->ok([
            'is_marketer' => (bool) $m,
            'rate' => $rate,
            'months' => array_values(config('smartmarket.marketer_commission_months', [30, 20, 20])),
            'stats' => $web->referralStats($all),
            'totals' => [
                'earned' => (float) $all->sum('commission_earned'),
                'pending' => (float) $all->sum('commission_pending'),
                'paid' => (float) $all->sum('paid_total'),
            ],
            'show' => $show,
            'items' => $list->map(fn ($r) => $this->referralRow($r))->values(),
        ]);
    }

    public function referral(int $id)
    {
        $m = $this->me();
        if (!$m) {
            return $this->fail('Only marketers have referrals.', 404, 'not_marketer');
        }
        $r = BusinessReferral::where('marketer_id', $m->id)->find($id);
        if (!$r) {
            return $this->fail('This referral isn’t one of yours.', 404, 'not_found');
        }
        $rate = (float) config('smartmarket.marketer_commission_percent', 30);
        // the website's private describe() (business, plan, invoices, commission)
        (fn () => $this->describe($r, $rate, true))->call(app(WebMarketer::class));

        return $this->ok($this->referralRow($r) + [
            'referral_code' => $r->referral_code ?? null,
            'discount' => (float) ($r->discount ?? 0),
            'months' => array_values(config('smartmarket.marketer_commission_months', [30, 20, 20])),
            'invoices' => collect($r->invoices)->map(fn ($i) => [
                'id' => (int) $i->id,
                'month' => (int) $i->month,
                'plan' => $i->tariff_name,
                'starts_at' => $i->starts_at,
                'expires_at' => $i->expires_at,
                'created_at' => $i->created_at,
                'amount' => (float) $i->amount,
                'rate' => (float) $i->rate,
                'commission' => (float) $i->commission,
                'paid' => $i->status === 'paid',
            ])->values(),
        ]);
    }

    private function referralRow($r): array
    {
        return [
            'id' => (int) $r->id,
            'business' => $r->business_name ?? $r->business_account,
            'business_account' => $r->business_account,
            'subdivision' => $r->subdivision_name,
            'plan' => $r->plan,
            'status' => (string) ($r->status ?? ''),
            'subscription_status' => $r->subscription_status,
            'active' => (bool) $r->is_active,
            'paid_total' => (float) $r->paid_total,
            'commission_earned' => (float) $r->commission_earned,
            'commission_pending' => (float) $r->commission_pending,
            'commission_upcoming' => (float) ($r->commission_upcoming ?? 0),
            'last_payment_at' => $r->last_payment_at ? \Illuminate\Support\Carbon::parse($r->last_payment_at)->toIso8601String() : null,
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }

    /* ------------------------------------------------------------------ leads */

    public function leads(Request $request)
    {
        $m = $this->me();
        if (!$m) {
            return $this->fail('Only marketers can add leads. Join the marketing team first.', 403, 'not_marketer');
        }
        $status = array_key_exists($request->query('status'), WebLeads::STATUSES) ? $request->query('status') : '';
        $mine = fn () => DB::connection('customer')->table('business_leads')->where('marketer_id', $m->id);
        $counts = rescue(fn () => $mine()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'), collect(), false);
        $rows = rescue(fn () => $mine()->when($status, fn ($q) => $q->where('status', $status))->orderByDesc('id')->limit(300)->get(), collect(), false);
        $this->decorate($rows);

        return $this->ok([
            'statuses' => collect(WebLeads::STATUSES)->map(fn ($s, $k) => ['key' => $k, 'label' => $s[0], 'text' => $s[2]])->values(),
            'counts' => $counts,
            'status' => $status,
            'items' => $rows->map(fn ($l) => $this->leadRow($l))->values(),
        ]);
    }

    public function leadOptions()
    {
        $hub = DB::connection('hub');

        return $this->ok([
            'markets' => rescue(fn () => $hub->table('sub_divisions')->where('status', 1)->orderBy('name')->get(['id', 'name']), collect(), false),
            'counties' => rescue(fn () => $hub->table('physical_counties')->orderBy('name')->get(['id', 'name']), collect(), false),
        ]);
    }

    public function towns(int $county)
    {
        return $this->ok(rescue(fn () => DB::connection('hub')->table('physical_towns')->where('physical_county_id', $county)->orderBy('name')->get(['id', 'name']), collect(), false));
    }

    public function areas(int $town)
    {
        return $this->ok(rescue(fn () => DB::connection('hub')->table('physical_places')->where('physical_town_id', $town)->orderBy('name')->get(['id', 'name']), collect(), false));
    }

    /** LeadController::store */
    public function storeLead(Request $request)
    {
        $m = $this->me();
        if (!$m) {
            return $this->fail('Only marketers can add leads. Join the marketing team first.', 403, 'not_marketer');
        }
        $phone = ['regex:/^\+?[0-9 ()-]{9,16}$/'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => array_merge(['required', 'string'], $phone),
            'phone_2' => array_merge(['nullable', 'string'], $phone),
            'email' => ['nullable', 'email', 'max:255'],
            'sub_division_id' => ['nullable', 'integer', Rule::exists('hub.sub_divisions', 'id')],
            'business_type' => ['nullable', 'string', 'max:100'],
            'county_id' => ['required', 'integer', Rule::exists('hub.physical_counties', 'id')],
            'town_id' => ['nullable', 'integer', Rule::exists('hub.physical_towns', 'id')],
            'place_id' => ['nullable', 'integer', Rule::exists('hub.physical_places', 'id')],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'name.required' => 'Enter the business name.',
            'phone.required' => 'Enter a phone number for the business.',
            'phone.regex' => 'Enter a phone number like 0712 345 678.',
            'phone_2.regex' => 'Enter a phone number like 0712 345 678.',
            'county_id.required' => 'Pick the county the business is in.',
        ]);

        $clean = fn ($p) => $p === null || $p === '' ? null : preg_replace('/[^0-9+]/', '', $p);
        $last9 = fn ($p) => $p ? substr(preg_replace('/\D/', '', $p), -9) : null;
        $data['phone'] = $clean($data['phone']);
        $data['phone_2'] = $clean($data['phone_2'] ?? null);
        if ($data['phone_2'] && $last9($data['phone_2']) === $last9($data['phone'])) {
            throw ValidationException::withMessages(['phone_2' => 'The second number is the same as the first.']);
        }
        $db = DB::connection('customer');
        $taken = $db->table('business_leads')
            ->where(fn ($q) => $q->where('phone', 'like', '%' . $last9($data['phone']))->orWhere('phone_2', 'like', '%' . $last9($data['phone'])))
            ->first(['id', 'name', 'marketer_id']);
        if ($taken) {
            throw ValidationException::withMessages(['phone' => $taken->marketer_id === $m->id
                ? 'You already added this number (' . $taken->name . ').'
                : 'This business is already on our leads list, so it can\'t be added again.']);
        }
        foreach ($data as $k => $v) {
            if (is_string($v)) {
                $data[$k] = trim($v) === '' ? null : trim($v);
            }
        }
        $id = $db->table('business_leads')->insertGetId($data + [
            'status' => 'new', 'source' => 'Marketer', 'marketer_id' => $m->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->ok(['id' => $id, 'message' => $data['name'] . ' was added to your leads. Our team will follow it up.'], [], 201);
    }

    public function lead(int $id)
    {
        $m = $this->me();
        $row = $m ? DB::connection('customer')->table('business_leads')->where('id', $id)->where('marketer_id', $m->id)->first() : null;
        if (!$row) {
            return $this->fail('This lead isn’t one of yours.', 404, 'not_found');
        }
        $this->decorate(collect([$row]));

        return $this->ok($this->leadRow($row) + [
            'contact_name' => $row->contact_name,
            'phone_2' => $row->phone_2,
            'email' => $row->email,
            'address' => $row->address,
            'notes' => $row->notes,
            'latitude' => $row->latitude !== null ? (float) $row->latitude : null,
            'longitude' => $row->longitude !== null ? (float) $row->longitude : null,
            'updated_at' => $row->updated_at ? \Illuminate\Support\Carbon::parse($row->updated_at)->toIso8601String() : null,
        ]);
    }

    private function leadRow($l): array
    {
        $s = WebLeads::STATUSES[$l->status] ?? null;

        return [
            'id' => (int) $l->id,
            'name' => $l->name,
            'phone' => $l->phone,
            'business_type' => $l->business_type,
            'market' => $l->market_name ?? null,
            'where' => $l->where ?? null,
            'status' => $l->status,
            'status_label' => $s[0] ?? ucfirst((string) $l->status),
            'status_text' => $s[2] ?? null,
            'created_at' => $l->created_at ? \Illuminate\Support\Carbon::parse($l->created_at)->toIso8601String() : null,
        ];
    }

    /** LeadController::decorate (market / county / town / area names) */
    private function decorate(Collection $leads): void
    {
        (fn () => $this->decorate($leads))->call(app(WebLeads::class));
    }

    private function me(): ?Marketer
    {
        $c = $this->customer();

        return $c ? Marketer::where('customer_id', $c->id)->first() : null;
    }
}
