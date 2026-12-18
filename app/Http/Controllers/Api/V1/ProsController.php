<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\ProsController as WebPros;
use App\Support\Professionals as P;
use Illuminate\Http\Request;

/**
 * Pros (professionals) for the app, from the website's ProsController.
 *
 *   GET  /pros                  ?kind=&q=&page=   directory, featured first
 *   GET  /pros/{account}        profile, services, links
 *   POST /pros/{account}/book   service_id?, name, phone, wanted_at (Y-m-d H:i), location?, note?
 */
class ProsController extends ApiController
{
    public function index(Request $request, WebPros $web)
    {
        if (!P::ready()) {
            return $this->ok([], ['categories' => $this->categories(), 'has_more' => false, 'page' => 1, 'available' => false]);
        }

        $d = app()->call([$web, 'index'])->getData();
        $pros = $d['pros'];

        return $this->ok(
            collect($pros->items())->map(fn ($p) => $this->card($p))->values(),
            ['categories' => $this->categories(), 'page' => $pros->currentPage(), 'has_more' => $pros->hasMorePages(), 'available' => true],
        );
    }

    public function show(Request $request, WebPros $web, string $account)
    {
        if (!P::ready() || !preg_match('/^PRO[0-9]+$/', $account)) {
            return $this->fail('This professional is not listed.', 404, 'not_found');
        }
        try {
            $d = app()->call([$web, 'show'], ['account' => $account])->getData();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return $this->fail('This professional is not listed.', 404, 'not_found');
        }
        $p = $d['p'];

        return $this->ok($this->card($p) + [
            'bio' => $p->bio ?? null,
            'years_experience' => $p->years_experience ?? null,
            'phone' => $p->phone ?? null,
            'whatsapp' => $p->whatsapp ?? null,
            'place' => $d['place'] ?: null,
            'done_jobs' => (int) $d['done'],
            'services' => collect($d['services'])->map(fn ($s) => [
                'id' => (int) $s->id, 'name' => $s->name, 'description' => $s->description ?? null,
                'price' => $s->price !== null ? (float) $s->price : null, 'duration_minutes' => $s->duration_minutes ?? null,
            ])->values(),
            'links' => collect($d['links'])->map(fn ($l) => ['platform' => $l->platform, 'url' => $l->url])->values(),
            'markets' => collect($d['markets'])->values(),
        ]);
    }

    public function book(Request $request, WebPros $web, string $account)
    {
        if (!P::ready() || !preg_match('/^PRO[0-9]+$/', $account)) {
            return $this->fail('This professional is not listed.', 404, 'not_found');
        }
        $request->merge(['via' => null, 'website' => null]);
        $response = app()->call([$web, 'book'], ['account' => $account]);
        $ref = session()->pull('booked');
        session()->forget('_flash.new');

        return $ref
            ? $this->ok(['reference' => $ref, 'message' => 'Booking sent. The professional will call you to confirm.'], [], 201)
            : $this->relay($response);
    }

    private function card(object $p): array
    {
        return [
            'account' => $p->account,
            'name' => $p->display_name,
            'profession' => $p->profession,
            'category' => $p->category,
            'category_label' => P::CATEGORIES[$p->category][0] ?? null,
            'photo' => P::mediaUrl($p->photo ?? null),
            'area' => $p->area ?? null,
            'rate_from' => isset($p->rate_from) && $p->rate_from !== null ? (float) $p->rate_from : null,
            'rate_unit' => $p->rate_unit ?? null,
            'works_from' => $p->works_from ?? null,
            'featured' => (bool) ($p->featured ?? false),
            'done_jobs' => isset($p->done_jobs) ? (int) $p->done_jobs : null,
        ];
    }

    private function categories(): array
    {
        return collect(P::CATEGORIES)->map(fn ($c, $key) => ['key' => $key, 'label' => $c[0]])->values()->all();
    }
}
