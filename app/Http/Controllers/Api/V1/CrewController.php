<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\Hub\FinanceController as WebFinance;
use App\Http\Controllers\Web\Hub\MarketerController as WebMarketer;
use App\Http\Controllers\Web\Hub\ProfessionalController as WebPro;
use App\Http\Controllers\Web\Hub\RiderController as WebRider;
use App\Models\Hub\Marketer;
use App\Models\Hub\Professional;
use App\Models\Hub\Rider;
use App\Models\Hub\RiderCarDetail;
use App\Models\Hub\RiderPersonalDetail;
use App\Support\Professionals as P;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * The rest of the Hub's team pages on the app. Saving runs the website's own controllers (same
 * rules, same files under media_root); their page redirects become the API's success / error.
 *
 *   GET  /crew/rider                     my rider account, its locality and the application
 *   PUT  /crew/rider                     edit my rider details            (RiderController::updateRider)
 *   POST /crew/rider/apply               apply to be a rider (multipart)  (RiderController::apply)
 *   POST /crew/rider/application         change everything on my rider account / application (multipart):
 *                                        details, locality, vehicle and any photo (a photo is replaced
 *                                        only when a new one is sent); a turned-down one goes back to review
 *   GET  /crew/professional              my professional profile, the lists for its form
 *   POST /crew/professional              create / edit it                 (ProfessionalController::save)
 *   GET  /crew/jobs?status=              my jobs
 *   GET  /crew/jobs/{id}                 one job
 *   PATCH /crew/jobs/{id}                accept / decline / done / cancel (ProfessionalController::updateJob)
 *   GET  /crew/finance                   rider and marketer earnings and payouts (FinanceController)
 */
class CrewController extends ApiController
{
    /* ------------------------------------------------------------------ rider */

    public function rider()
    {
        $c = $this->customer();
        $r = Rider::where('customer_id', $c->id)->first();
        $media = fn ($p) => P::mediaUrl($p);
        $name = fn (string $table, $id) => $id ? DB::table($table)->where('id', $id)->value('name') : null;

        // a rider account a business added but never applied for: the same as none (they can apply)
        if (!$r || $r->account_status === 'business') {
            return $this->ok(['rider' => null, 'business_rider' => (bool) $r]);
        }
        $pd = RiderPersonalDetail::where('rider_id', $r->id)->first();
        $car = RiderCarDetail::where('rider_id', $r->id)->first();

        return $this->ok([
            'rider' => [
                'account' => $r->rider_account,
                'status' => (string) $r->account_status,
                'name' => $r->name,
                'phone' => $r->phone,
                'email' => $r->email,
                'national_id' => $r->national_id,
                'license_number' => $r->license_number,
                'date_of_birth' => $r->date_of_birth ? \Illuminate\Support\Carbon::parse($r->date_of_birth)->toDateString() : null,
                'mpesa_number' => $r->mpesa_number,
                'county_id' => $r->county_id ? (int) $r->county_id : null,
                'town_id' => $r->town_id ? (int) $r->town_id : null,
                'place_id' => $r->place_id ? (int) $r->place_id : null,
                'county' => $name('physical_counties', $r->county_id),
                'town' => $name('physical_towns', $r->town_id),
                'place' => $name('physical_places', $r->place_id),
                'comment' => trim((string) ($r->comment ?? '')) ?: null,
                'comment_at' => ($r->comment_at ?? $r->updated_at) ? \Illuminate\Support\Carbon::parse($r->comment_at ?? $r->updated_at)->toIso8601String() : null,
                'sent_at' => $r->created_at?->toIso8601String(),
                'updated_at' => $r->updated_at?->toIso8601String(),
                'documents' => [
                    'passport_photo' => $media($pd->passport_photo ?? null),
                    'id_front_photo' => $media($pd->id_front_photo ?? null),
                    'id_back_photo' => $media($pd->id_back_photo ?? null),
                    'license_photo' => $media($pd->license_photo ?? null),
                ],
                'vehicle' => $car ? [
                    'type' => $car->vehicle_type,
                    'make' => $car->vehicle_make,
                    'model' => $car->vehicle_model,
                    'plate_number' => $car->plate_number,
                    'front_photo' => $media($car->front_photo),
                    'side_photo' => $media($car->side_photo),
                    'back_photo' => $media($car->back_photo),
                    'logbook_photo' => $media($car->logbook_photo),
                ] : null,
            ],
        ]);
    }

    public function updateRider()
    {
        return $this->page(app()->call([app(WebRider::class), 'updateRider']));
    }

    public function apply()
    {
        return $this->page(app()->call([app(WebRider::class), 'apply']), 201);
    }

    /** photos a rider can replace, and where each is kept (the same files the website's apply() writes) */
    private const RIDER_PHOTOS = [
        'passport_photo' => ['personal', 'passport', 'passport'],
        'id_front_photo' => ['personal', 'identification', 'id_front'],
        'id_back_photo' => ['personal', 'identification', 'id_back'],
        'license_photo' => ['personal', 'identification', 'license'],
        'front_photo' => ['car', 'vehicle', 'front_photo'],
        'side_photo' => ['car', 'vehicle', 'side_photo'],
        'back_photo' => ['car', 'vehicle', 'back_photo'],
        'logbook_photo' => ['car', 'logbook', 'logbook'],
    ];

    public function updateApplication(\Illuminate\Http\Request $request)
    {
        [$code, $message, $error] = self::saveRiderApplication($request, (int) $this->customer()->id);

        return $code === 200 ? $this->ok(['message' => $message]) : $this->fail($message, $code, $error);
    }

    /** true while documents and vehicle photos may still be changed (the application is not decided yet) */
    public static function riderPhotosEditable(?string $status): bool
    {
        return in_array($status, ['pending', 'processing', 'rejected'], true);
    }

    /**
     * Saves a rider's changed application / account (the app's edit page and the website's
     * application page share it). Answers [200, message, null] or [code, message, error key].
     */
    public static function saveRiderApplication(\Illuminate\Http\Request $request, int $customerId): array
    {
        $rider = Rider::where('customer_id', $customerId)->first();
        if (!$rider || $rider->account_status === 'business') {
            return [404, 'You don’t have a rider account yet. Apply first.', 'not_a_rider'];
        }
        $pd = RiderPersonalDetail::where('rider_id', $rider->id)->first();
        $car = RiderCarDetail::where('rider_id', $rider->id)->first();

        // once approved, documents and vehicle photos are view-only: the team checked them.
        // Only an application still being decided (pending / under review / turned down) may change them.
        $photosLocked = !self::riderPhotosEditable($rider->account_status);
        if ($photosLocked) {
            foreach (array_keys(self::RIDER_PHOTOS) as $field) {
                if ($request->hasFile($field)) {
                    return [
                        422,
                        'Documents and vehicle photos can’t be changed on an approved rider account. Call us on ' . config('smartmarket.contact.phone') . ' if one needs updating.',
                        'documents_locked',
                    ];
                }
            }
        }

        // a required photo may be left out when one is already on the account (or when they are locked)
        $photo = 'image|mimes:jpg,jpeg,png,webp|max:5120';
        $need = fn ($has) => ($has || $photosLocked ? 'nullable|' : 'required|') . $photo;

        $v = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'required|email|max:255',
            'national_id' => 'required|string|max:30',
            'license_number' => 'nullable|string|max:50',
            'date_of_birth' => 'nullable|date|before_or_equal:' . now()->subYears(18)->toDateString(),
            'mpesa_number' => 'required|string|max:20',
            'county_id' => 'required|integer|exists:physical_counties,id',
            'town_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('physical_towns', 'id')->where('physical_county_id', (int) $request->input('county_id'))],
            'place_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('physical_places', 'id')->where('physical_town_id', (int) $request->input('town_id'))],
            'vehicle_type' => 'required|in:motorcycle,car,bicycle,van,truck',
            'vehicle_make' => 'nullable|string|max:60',
            'vehicle_model' => 'nullable|string|max:60',
            'plate_number' => 'required|string|max:20',
            'passport_photo' => $need($pd?->passport_photo),
            'id_front_photo' => $need($pd?->id_front_photo),
            'id_back_photo' => $need($pd?->id_back_photo),
            'license_photo' => 'nullable|' . $photo,
            'front_photo' => $need($car?->front_photo),
            'side_photo' => $need($car?->side_photo),
            'back_photo' => $need($car?->back_photo),
            'logbook_photo' => 'nullable|' . $photo,
        ], [
            '*.uploaded' => 'The :attribute could not be uploaded. Please choose a smaller photo.',
            '*.max' => 'The :attribute must be under 5 MB.',
            'date_of_birth.before_or_equal' => 'Riders must be at least 18 years old.',
            'town_id.exists' => 'Choose a town in the county you picked.',
            'place_id.exists' => 'Choose a place in the town you picked.',
        ], [
            'county_id' => 'county', 'town_id' => 'town', 'mpesa_number' => 'M-Pesa number',
            'passport_photo' => 'passport photo', 'id_front_photo' => 'ID front photo', 'id_back_photo' => 'ID back photo',
            'front_photo' => 'vehicle front photo', 'side_photo' => 'vehicle side photo', 'back_photo' => 'vehicle back photo',
        ]);

        $root = config('app.media_root') . "/img/hub/riders/{$rider->rider_account}";
        $saved = ['personal' => [], 'car' => []];
        foreach (self::RIDER_PHOTOS as $field => [$group, $folder, $stem]) {
            if (!$request->hasFile($field)) continue;
            $file = $request->file($field);
            \Illuminate\Support\Facades\File::ensureDirectoryExists("{$root}/{$folder}");
            // a new name each time, so phones and the hub don't keep showing the old picture
            $name = "{$rider->rider_account}_{$stem}_" . now()->format('YmdHis') . '.' . strtolower($file->getClientOriginalExtension() ?: 'jpg');
            $file->move("{$root}/{$folder}", $name);
            $saved[$group][$field] = "img/hub/riders/{$rider->rider_account}/{$folder}/{$name}";
        }

        $wasRejected = $rider->account_status === 'rejected';
        DB::connection('customer')->transaction(function () use ($rider, $v, $saved, $wasRejected) {
            $rider->fill([
                'name' => $v['name'],
                'phone' => $v['phone'],
                'email' => $v['email'],
                'national_id' => $v['national_id'],
                'license_number' => $v['license_number'] ?? null,
                'date_of_birth' => $v['date_of_birth'] ?? $rider->date_of_birth,
                'mpesa_number' => $v['mpesa_number'],
                'county_id' => $v['county_id'],
                'town_id' => $v['town_id'] ?? null,
                'place_id' => $v['place_id'] ?? null,
            ]);
            // turned down: the changed application goes back to the team for review
            if ($wasRejected) $rider->account_status = 'pending';
            $rider->save();

            if ($saved['personal']) {
                RiderPersonalDetail::updateOrCreate(['rider_id' => $rider->id], $saved['personal']);
            }
            RiderCarDetail::updateOrCreate(['rider_id' => $rider->id], [
                'vehicle_type' => $v['vehicle_type'],
                'vehicle_make' => (string) ($v['vehicle_make'] ?? ''),
                'vehicle_model' => (string) ($v['vehicle_model'] ?? ''),
                'plate_number' => strtoupper($v['plate_number']),
            ] + $saved['car']);
        });

        return [200, $wasRejected
            ? 'Your application was updated and sent to the Smart Market team again.'
            : 'Your rider account was updated.', null];
    }

    /* ------------------------------------------------------------------ professional */

    public function professional()
    {
        if (!P::ready()) {
            return $this->fail('Professional profiles are not open yet. Please try again later.', 503, 'not_ready');
        }
        $db = P::db();
        $pro = Professional::mine();
        $tariffs = rescue(fn () => $db->table('professional_tariffs')->where('is_active', true)->orderBy('amount')->get(), collect(), false);
        $lists = [
            'categories' => collect(P::CATEGORIES)->map(fn ($c, $k) => ['id' => $k, 'name' => $c[0]])->values(),
            'works_from' => collect(P::WORKS_FROM)->map(fn ($v, $k) => ['id' => $k, 'name' => $v])->values(),
            'platforms' => collect(P::PLATFORMS)->map(fn ($p, $k) => ['id' => $k, 'name' => $p[0]])->values(),
            'markets' => P::subdivisions()->map(fn ($n, $id) => ['id' => (int) $id, 'name' => $n])->values(),
            'counties' => rescue(fn () => DB::connection('hub')->table('physical_counties')->orderBy('name')->get(['id', 'name']), collect(), false),
            'tariffs' => $tariffs->map(fn ($t) => [
                'id' => (int) $t->id,
                'name' => $t->name,
                'amount' => (float) $t->amount,
                'cycle' => P::CYCLES[$t->billing_cycle ?? 'monthly'][0] ?? null,
                'max_services' => $t->max_services ? (int) $t->max_services : null,
                'description' => $t->description ?? null,
            ])->values(),
            'rate_units' => [['id' => 'job', 'name' => 'per job'], ['id' => 'hour', 'name' => 'per hour'], ['id' => 'day', 'name' => 'per day'], ['id' => 'session', 'name' => 'per session']],
        ];
        if (!$pro) {
            return $this->ok(['pro' => null] + $lists);
        }

        $status = P::STATUSES[$pro->account_status] ?? null;
        $jobCounts = $db->table('professional_jobs')->where('professional_id', $pro->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $tariff = $pro->tariff_id ? $db->table('professional_tariffs')->where('id', $pro->tariff_id)->first() : null;

        return $this->ok([
            'pro' => [
                'account' => $pro->account,
                'status' => $pro->account_status,
                'status_label' => $status[0] ?? ucfirst((string) $pro->account_status),
                'status_text' => P::MINE[$pro->account_status] ?? null,
                'note' => trim((string) ($pro->comment ?? '')) ?: null,
                'display_name' => $pro->display_name,
                'profession' => $pro->profession,
                'category' => $pro->category,
                'category_label' => P::CATEGORIES[$pro->category][0] ?? null,
                'bio' => $pro->bio,
                'phone' => $pro->phone,
                'whatsapp' => $pro->whatsapp,
                'email' => $pro->email,
                'county_id' => $pro->county_id ? (int) $pro->county_id : null,
                'town_id' => $pro->town_id ? (int) $pro->town_id : null,
                'area' => $pro->area,
                'works_from' => $pro->works_from,
                'works_from_label' => P::WORKS_FROM[$pro->works_from] ?? null,
                'rate_from' => $pro->rate_from !== null ? (float) $pro->rate_from : null,
                'rate_unit' => $pro->rate_unit,
                'years_experience' => $pro->years_experience !== null ? (int) $pro->years_experience : null,
                'tariff_id' => $pro->tariff_id ? (int) $pro->tariff_id : null,
                'tariff' => $tariff->name ?? null,
                'paid_until' => rescue(fn () => $db->table('professional_subscriptions')->where('professional_id', $pro->id)->where('status', 'active')->where('ends_at', '>', now())->max('ends_at'), null, false),
                'link' => $pro->account_status === 'active' ? P::publicUrl($pro->account) : null,
                'links' => $db->table('professional_links')->where('professional_id', $pro->id)->pluck('url', 'platform'),
                'markets' => $db->table('professional_subdivisions')->where('professional_id', $pro->id)->pluck('sub_division_id')->map(fn ($id) => (int) $id)->values(),
                'services' => $db->table('professional_services')->where('professional_id', $pro->id)->orderBy('sort')->orderBy('id')->get()->map(fn ($s) => [
                    'name' => $s->name,
                    'description' => $s->description,
                    'price' => $s->price !== null ? (float) $s->price : null,
                    'duration' => $s->duration_minutes !== null ? (int) $s->duration_minutes : null,
                ])->values(),
                'job_counts' => $jobCounts,
            ],
        ] + $lists);
    }

    public function saveProfessional()
    {
        return $this->page(app()->call([app(WebPro::class), 'save']));
    }

    public function jobs(\Illuminate\Http\Request $request)
    {
        $pro = P::ready() ? Professional::mine() : null;
        if (!$pro) {
            return $this->fail('Create your professional profile first.', 404, 'not_professional');
        }
        $status = array_key_exists($request->query('status'), P::JOB_STATUSES) ? $request->query('status') : '';
        $mine = fn () => P::db()->table('professional_jobs')->where('professional_id', $pro->id);
        $counts = $mine()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $jobs = $mine()->when($status, fn ($q) => $q->where('status', $status))
            ->orderByRaw("case when status = 'new' then 0 when status = 'accepted' then 1 else 2 end")
            ->orderByDesc('id')->limit(300)->get();

        return $this->ok([
            'statuses' => collect(P::JOB_STATUSES)->map(fn ($s, $k) => ['key' => $k, 'label' => $s[0]])->values(),
            'counts' => $counts,
            'items' => $jobs->map(fn ($j) => $this->job($j))->values(),
        ]);
    }

    public function showJob(int $id)
    {
        $pro = P::ready() ? Professional::mine() : null;
        $job = $pro ? P::db()->table('professional_jobs')->where('id', $id)->where('professional_id', $pro->id)->first() : null;
        if (!$job) {
            return $this->fail('This job isn’t one of yours.', 404, 'not_found');
        }

        return $this->ok($this->job($job, true));
    }

    public function updateJob(int $id)
    {
        return $this->page(app()->call([app(WebPro::class), 'updateJob'], ['id' => $id]));
    }

    private function job(object $j, bool $full = false): array
    {
        $row = [
            'id' => (int) $j->id,
            'reference' => $j->reference ?? ('#' . $j->id),
            'status' => $j->status,
            'status_label' => P::JOB_STATUSES[$j->status][0] ?? ucfirst((string) $j->status),
            'service' => $j->service_name ?? null,
            'customer' => $j->customer_name ?? null,
            'when' => isset($j->wanted_at) && $j->wanted_at ? \Illuminate\Support\Carbon::parse($j->wanted_at)->toIso8601String() : null,
            'price' => isset($j->price) && $j->price !== null ? (float) $j->price : null,
            'created_at' => $j->created_at ? \Illuminate\Support\Carbon::parse($j->created_at)->toIso8601String() : null,
        ];
        if ($full) {
            $row += [
                'phone' => $j->customer_phone ?? null,
                'where' => $j->location ?? null,
                'note' => $j->note ?? null,
                'reply' => $j->reply ?? null,
                'source' => $j->source ?? null,
                'responded_at' => !empty($j->responded_at) ? \Illuminate\Support\Carbon::parse($j->responded_at)->toIso8601String() : null,
                'completed_at' => !empty($j->completed_at) ? \Illuminate\Support\Carbon::parse($j->completed_at)->toIso8601String() : null,
                'next' => ['new' => ['accepted', 'declined'], 'accepted' => ['done', 'cancelled']][$j->status] ?? [],
            ];
        }

        return $row;
    }

    /* ------------------------------------------------------------------ finance */

    public function finance()
    {
        $c = $this->customer();
        $web = app(WebFinance::class);
        $rider = Rider::where('customer_id', $c->id)->first();
        $marketer = Marketer::where('customer_id', $c->id)->first();
        $day = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->toIso8601String() : null;
        $payouts = fn ($list) => collect($list)->map(fn ($p) => [
            'reference' => $p->reference ?? null,
            'description' => $p->description ?? 'Payout',
            'amount' => (float) $p->amount,
            'status' => $p->status,
            'receipt' => $p->receipt ?? null,
            'date' => $day($p->date ?? null),
            'failure' => $p->failure ?? null,
        ])->values();

        $r = $rider ? (fn () => $this->rider($rider))->call($web) : null;
        $m = $marketer ? (fn () => $this->marketer($marketer, app(WebMarketer::class)))->call($web) : null;

        return $this->ok([
            'rider' => $r ? [
                'account' => $r['account'],
                'earned' => $r['earned'],
                'today' => $r['today'],
                'count' => $r['count'],
                'deduction_rate' => $r['deductionRate'],
                'deduction' => $r['deduction'],
                'paid' => $r['paid'],
                'on_the_way' => $r['onTheWay'],
                'payable' => $r['payable'],
                'pay_to' => $r['payTo'],
                'payouts' => $payouts($r['payouts']),
                'deliveries' => collect($r['deliveries'])->take(100)->map(fn ($d) => [
                    'id' => (int) $d->id,
                    'number' => $d->delivery_number,
                    'shop' => $d->pickup_name,
                    'customer' => $d->customer_name,
                    'fee' => (float) $d->fee,
                    'at' => $day($d->done_at),
                ])->values(),
            ] : null,
            'marketer' => $m ? [
                'code' => $m['code'],
                'earned' => $m['commission'],
                'pending' => $m['pending'],
                'paid' => $m['paid'],
                'on_the_way' => $m['onTheWay'],
                'payable' => $m['payable'],
                'pay_to' => $m['payTo'],
                'stats' => $m['stats'],
                'payouts' => $payouts($m['payouts']),
            ] : null,
        ]);
    }

    /* ------------------------------------------------------------------ helpers */

    /**
     * A website action that answers with a page (redirect + flash message): success / info is an
     * OK with its message, error is a failure. Validation errors are thrown before this and come
     * back as the API's usual 422 with the field messages.
     */
    private function page($response, int $okStatus = 200)
    {
        if ($response instanceof RedirectResponse) {
            $error = session()->pull('error');
            $message = session()->pull('success') ?: session()->pull('info');
            session()->forget('_flash');
            if ($error) {
                return $this->fail((string) $error, 409, 'action_failed');
            }

            return $this->ok(['message' => (string) ($message ?: 'Saved.')], [], $okStatus);
        }

        return $this->relay($response);
    }
}
