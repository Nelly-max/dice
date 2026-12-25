<?php

namespace App\Http\Controllers\Web\Hub;

use App\Http\Controllers\Controller;

use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;


use App\Models\Hub\Rider;
use App\Models\Hub\RiderApplication;
use App\Models\Hub\RiderPersonalDetail;
use App\Models\Hub\RiderCarDetail;
use App\Models\Customer\Delivery;
use App\Models\Customer\DeliveryRiderRequest;

use App\Models\Hub\RiderLocation;

use App\Models\Subdivision;

class RiderController extends Controller
{
    private function rider(): Rider
    {
        return Rider::where(
            'customer_id',
            Auth::guard('customer')->id()
        )->firstOrFail();
    }

    public function index()
    {
        
    }


public function riderAccount()
{
    $customerId = auth('customer')->id();

    $rider = Rider::where('customer_id', $customerId)
        ->first();

    // not approved yet (pending, in review or not approved): the "Rider" page is the
    // application itself, with its progress on top
    // added as a rider by a business (account_status "business") but never applied:
    // show the page as for someone without a rider account, so they can apply
    if ($rider && $rider->account_status === 'business') {
        return view('Hub.rider', ['rider' => null]);
    }

    if ($rider && in_array($rider->account_status, ['pending', 'processing', 'rejected'], true)) {
        return redirect()->route('hub.account.rider.view');
    }

    return view('Hub.rider', [
        'rider' => $rider,
        'locality' => $rider ? $this->localityNames($rider) : null,
    ]);
}

    /** County, town and place names for a rider (null where not set). */
    private function localityNames(Rider $rider): array
    {
        $name = fn (string $table, $id) => $id
            ? DB::table($table)->where('id', $id)->value('name')
            : null;

        return [
            'county' => $name('physical_counties', $rider->county_id),
            'town' => $name('physical_towns', $rider->town_id),
            'place' => $name('physical_places', $rider->place_id),
        ];
    }




    public function editRider()
    {
        $customerId = auth('customer')->id();

        /*
        |--------------------------------------------------------------------------
        | Get rider belonging to the logged-in customer
        |--------------------------------------------------------------------------
        */
        $rider = Rider::where('customer_id', $customerId)
            ->firstOrFail();

        /*
        |--------------------------------------------------------------------------
        | Show edit page
        |--------------------------------------------------------------------------
        */
        // county list for the locality pickers; towns / places are loaded by select.js
        $counties = DB::table('physical_counties')
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return view('Hub.editRider', compact('rider', 'counties'));
    }





public function updateRider(Request $request)
{
    $customerId = auth('customer')->id();

    /*
    |--------------------------------------------------------------------------
    | Get authenticated customer's rider
    |--------------------------------------------------------------------------
    */
    $rider = Rider::where('customer_id', $customerId)
        ->firstOrFail();

    // phone numbers come formatted ("0745 286 733"): keep digits and a leading +
    $clean = fn ($v) => $v === null ? null : preg_replace('/(?!^\+)[^\d]/', '', trim($v));
    $request->merge([
        'phone' => $clean($request->input('phone')),
        'mpesa_number' => $clean($request->input('mpesa_number')),
        'place_id' => $request->filled('place_id') ? $request->input('place_id') : null,
    ]);


    /*
    |--------------------------------------------------------------------------
    | Validate
    |--------------------------------------------------------------------------
    */
    $validated = $request->validate([

        'name' => [
            'required',
            'string',
            'max:50',
            'regex:/^[A-Za-z0-9 ]+$/',
        ],

        'phone' => [
            'required',
            'string',
            'max:20',
        ],

        'email' => [
            'required',
            'email',
            'max:255',
        ],

        'national_id' => [
            'required',
            'string',
            'max:20',
        ],

        'license_number' => [
            'nullable',
            'string',
            'max:50',
        ],

        'date_of_birth' => [
            'required',
            'date',
            'before_or_equal:' . now()->subYears(18)->format('Y-m-d'),
            'after_or_equal:' . now()->subYears(80)->format('Y-m-d'),
        ],

        'mpesa_number' => [
            'required',
            'string',
            'max:20',
        ],

        // locality: the town must be in the county, the place in the town
        'county_id' => [
            'required',
            'integer',
            'exists:physical_counties,id',
        ],

        'town_id' => [
            'nullable',
            'integer',
            \Illuminate\Validation\Rule::exists('physical_towns', 'id')
                ->where('physical_county_id', (int) $request->input('county_id')),
        ],

        'place_id' => [
            'nullable',
            'integer',
            \Illuminate\Validation\Rule::exists('physical_places', 'id')
                ->where('physical_town_id', (int) $request->input('town_id')),
        ],

    ], [
        'county_id.required' => 'Choose your county.',
        'town_id.exists' => 'Choose a town in the county you picked.',
        'place_id.exists' => 'Choose a place in the town you picked.',
    ]);


    /*
    |--------------------------------------------------------------------------
    | Update rider
    |--------------------------------------------------------------------------
    */
    $rider->update([

        'name' => $validated['name'],

        'phone' => $validated['phone'],

        'email' => $validated['email'],

        'national_id' => $validated['national_id'],

        'license_number' => $validated['license_number'] ?? null,

        'date_of_birth' => $validated['date_of_birth'],

        'mpesa_number' => $validated['mpesa_number'],

        'county_id' => $validated['county_id'],

        'town_id' => $validated['town_id'] ?? null,

        'place_id' => $validated['place_id'] ?? null,

    ]);

    // an active rider's earnings follow the M-Pesa number they just saved (SMS when it changed)
    \App\Support\RiderPayout::afterRiderSaved($rider->fresh() ?? $rider);


    /*
    |--------------------------------------------------------------------------
    | Redirect
    |--------------------------------------------------------------------------
    */
    return redirect()
        ->route('hub.account.rider.index')
        ->with('success', 'Rider details updated successfully.');
}

    


    public function viewApplication()
    {
        $customerId = auth('customer')->id();


        /*
        |--------------------------------------------------------------------------
        | Rider
        |--------------------------------------------------------------------------
        */
        $rider = Rider::where('customer_id', $customerId)
            ->firstOrFail();


        /*
        |--------------------------------------------------------------------------
        | Personal Documents
        |--------------------------------------------------------------------------
        */
        $personalDetails = RiderPersonalDetail::where('rider_id', $rider->id)
            ->first();


        /*
        |--------------------------------------------------------------------------
        | Vehicle Details
        |--------------------------------------------------------------------------
        */
        $carDetails = RiderCarDetail::where('rider_id', $rider->id)
            ->first();


        /*
        |--------------------------------------------------------------------------
        | Locality
        |--------------------------------------------------------------------------
        */
        $counties = DB::table('physical_counties')
            ->orderBy('name')
            ->get();

        $town = $rider->town_id
            ? DB::table('physical_towns')
                ->where('id', $rider->town_id)
                ->first()
            : null;

        $place = $rider->place_id
            ? DB::table('physical_places')
                ->where('id', $rider->place_id)
                ->first()
            : null;


        // documents and vehicle photos: shown always, changeable only while the application is
        // still being decided (pending / under review / turned down), like the app
        $photosEditable = \App\Http\Controllers\Api\V1\CrewController::riderPhotosEditable($rider->account_status);

        return view('Hub.viewRiderApplication', compact(
            'rider',
            'personalDetails',
            'carDetails',
            'counties',
            'town',
            'place',
            'photosEditable'
        ));


    }


    /**
     * The application page's "Save changes" (Hub/viewRiderApplication): the same save as the app's
     * edit page (Api\V1\CrewController::saveRiderApplication) — photos only while not yet approved.
     */
    public function updateApplication(Request $request)
    {
        [$code, $message] = \App\Http\Controllers\Api\V1\CrewController::saveRiderApplication(
            $request,
            (int) Auth::guard('customer')->id()
        );

        if ($code !== 200) {
            return back()->withInput()->with('error', $message);
        }

        return redirect()->route('hub.account.rider.view')->with('success', $message);
    }

    public function riderApplication()
    {

        $subdivisions = Subdivision::where('status', 1)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $counties = DB::table('physical_counties')
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return view('Hub.riderApplication', compact('subdivisions', 'counties'));
    }

    public function apply(Request $request)
    {
        // one rider account per customer
        $existing = Rider::where('customer_id', Auth::guard('customer')->id())->first();

        // a rider account a business created for this customer (status "business") is reused:
        // the application fills it in and moves it to "pending" instead of creating a second account
        $businessRider = $existing && $existing->account_status === 'business' ? $existing : null;

        if ($existing && !$businessRider) {
            return redirect()
                ->route('hub.account.rider.index')
                ->with('info', 'You already have a rider account.');
        }

        // photos: up to 5 MB each (the form also shrinks them in the browser before sending)
        $photo = 'image|mimes:jpg,jpeg,png,webp|max:5120';

        $validated = $request->validate([

            // Rider details
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'required|email',
            'national_id' => 'required|string|max:30',
            'license_number' => 'nullable|string',
            'date_of_birth' => 'nullable|date',


            // Locality (the county is needed; town and place are optional)
            'county_id' => 'required',
            'town_id' => 'nullable',
            'place_id' => 'nullable',


            // Payment
            'mpesa_number' => 'required|string|max:20',


            // Vehicle
            // optional: a motorbike unless another type is chosen
            'vehicle_type' => 'nullable|in:motorcycle,car,bicycle,van,truck',
            // make and model are optional (the columns are NOT NULL, so blanks are saved as '')
            'vehicle_make' => 'nullable|string|max:60',
            'vehicle_model' => 'nullable|string|max:60',
            'plate_number' => 'required|string',


            // Documents
            'passport_photo' => 'required|' . $photo,
            'id_front_photo' => 'required|' . $photo,
            'id_back_photo' => 'required|' . $photo,
            'license_photo' => 'nullable|' . $photo,


            // Vehicle images
            'front_photo' => 'required|' . $photo,
            'side_photo' => 'required|' . $photo,
            'back_photo' => 'required|' . $photo,
            'logbook_photo' => 'nullable|' . $photo,

            // the rider terms (incl. the 10% service fee on each delivery) must be agreed to
            'accept_terms' => 'accepted',

        ], [
            'accept_terms.accepted' => 'Please read the rider terms and tick the box to agree before applying.',
            '*.uploaded' => 'The :attribute could not be uploaded. Please choose a smaller photo (under 5 MB).',
            '*.max'      => 'The :attribute must be under 5 MB.',
            '*.mimes'    => 'The :attribute must be a JPG, PNG or WebP photo.',
            '*.image'    => 'The :attribute must be a photo (JPG, PNG or WebP).',
        ], [
            'county_id'      => 'county',
            'town_id'        => 'town',
            'id_front_photo' => 'ID front photo',
            'id_back_photo'  => 'ID back photo',
            'front_photo'    => 'vehicle front photo',
            'side_photo'     => 'vehicle side photo',
            'back_photo'     => 'vehicle back photo',
            'mpesa_number'   => 'M-Pesa number',
        ]);



        DB::connection('customer')->transaction(function () use ($request, $businessRider) {


            /*
            |--------------------------------------------------------------------------
            | Generate Rider Account
            |--------------------------------------------------------------------------
            */

            $riderAccount = $businessRider ? $businessRider->rider_account : $this->generateRiderAccount();



            /*
            |--------------------------------------------------------------------------
            | Create Rider
            |--------------------------------------------------------------------------
            */

            $customer = Auth::guard('customer')->user();

            $riderData = [

                'customer_id' => $customer->id,

                'rider_account' => $riderAccount,

                'national_id' => $request->national_id,

                'license_number' => $request->license_number,

                'name' => $request->name,

                'date_of_birth' => $request->date_of_birth,

                'phone' => $request->phone,

                'email' => $request->email,

                'mpesa_number' => $request->mpesa_number,

                'county_id' => $request->county_id,

                'town_id' => $request->town_id ?: null,

                'place_id' => $request->place_id ?: null,

                'account_status' => 'pending',

            ];

            if ($businessRider) {
                $rider = Rider::whereKey($businessRider->id)->lockForUpdate()->firstOrFail();
                $rider->fill($riderData)->save();
            } else {
                $rider = Rider::create($riderData);
            }




            /*
            |--------------------------------------------------------------------------
            | Rider Media Root
            |--------------------------------------------------------------------------
            */


            $mediaFolder = config('app.media_root')
                . "/img/hub/riders/{$rider->rider_account}";




            /*
            |--------------------------------------------------------------------------
            | Personal Documents
            |--------------------------------------------------------------------------
            */


            $passport = null;

            $identificationFolder = $mediaFolder . "/identification";

            $passportFolder = $mediaFolder . "/passport";


            File::ensureDirectoryExists($identificationFolder);

            File::ensureDirectoryExists($passportFolder);



            /*
            |--------------------------------------------------------------------------
            | Passport
            |--------------------------------------------------------------------------
            */


            if($request->hasFile('passport_photo')) {


                $file = $request->file('passport_photo');

                $extension = $file->getClientOriginalExtension();


                $filename =
                    "{$rider->rider_account}_passport.{$extension}";


                $file->move(
                    $passportFolder,
                    $filename
                );


                $passport =
                    "img/hub/riders/{$rider->rider_account}/passport/{$filename}";

            }




            /*
            |--------------------------------------------------------------------------
            | ID Front
            |--------------------------------------------------------------------------
            */


            $file = $request->file('id_front_photo');

            $extension = $file->getClientOriginalExtension();


            $filename =
                "{$rider->rider_account}_id_front.{$extension}";


            $file->move(
                $identificationFolder,
                $filename
            );


            $idFront =
                "img/hub/riders/{$rider->rider_account}/identification/{$filename}";




            /*
            |--------------------------------------------------------------------------
            | ID Back
            |--------------------------------------------------------------------------
            */


            $file = $request->file('id_back_photo');

            $extension = $file->getClientOriginalExtension();


            $filename =
                "{$rider->rider_account}_id_back.{$extension}";


            $file->move(
                $identificationFolder,
                $filename
            );


            $idBack =
                "img/hub/riders/{$rider->rider_account}/identification/{$filename}";





            /*
            |--------------------------------------------------------------------------
            | Licence
            |--------------------------------------------------------------------------
            */


            $license = null;


            if($request->hasFile('license_photo')) {


                $file = $request->file('license_photo');

                $extension = $file->getClientOriginalExtension();


                $filename =
                    "{$rider->rider_account}_license.{$extension}";


                $file->move(
                    $identificationFolder,
                    $filename
                );


                $license =
                    "img/hub/riders/{$rider->rider_account}/identification/{$filename}";

            }





            RiderPersonalDetail::updateOrCreate(['rider_id' => $rider->id], [

                'rider_id' => $rider->id,

                'passport_photo' => $passport,

                'id_front_photo' => $idFront,

                'id_back_photo' => $idBack,

                'license_photo' => $license,

            ]);






            /*
            |--------------------------------------------------------------------------
            | Vehicle Images
            |--------------------------------------------------------------------------
            */


            $vehicleFolder = $mediaFolder . "/vehicle";


            File::ensureDirectoryExists($vehicleFolder);



            $vehicleImages = [];



            foreach([

                'front_photo',
                'side_photo',
                'back_photo'

            ] as $photo) {



                $file = $request->file($photo);


                $extension = $file->getClientOriginalExtension();


                $filename =
                    "{$rider->rider_account}_{$photo}.{$extension}";



                $file->move(
                    $vehicleFolder,
                    $filename
                );



                $vehicleImages[$photo] =
                    "img/hub/riders/{$rider->rider_account}/vehicle/{$filename}";


            }





            /*
            |--------------------------------------------------------------------------
            | Logbook
            |--------------------------------------------------------------------------
            */


            $logbook = null;



            if($request->hasFile('logbook_photo')) {


                $logbookFolder = $mediaFolder . "/logbook";


                File::ensureDirectoryExists($logbookFolder);



                $file = $request->file('logbook_photo');


                $extension = $file->getClientOriginalExtension();


                $filename =
                    "{$rider->rider_account}_logbook.{$extension}";


                $file->move(
                    $logbookFolder,
                    $filename
                );


                $logbook =
                    "img/hub/riders/{$rider->rider_account}/logbook/{$filename}";

            }





            /*
            |--------------------------------------------------------------------------
            | Save Vehicle Details
            |--------------------------------------------------------------------------
            */


            RiderCarDetail::updateOrCreate(['rider_id' => $rider->id], [


                'rider_id' => $rider->id,


                'vehicle_type' => $request->vehicle_type ?: 'motorcycle',


                'vehicle_make' => (string) ($request->vehicle_make ?? ''),


                'vehicle_model' => (string) ($request->vehicle_model ?? ''),


                'plate_number' => strtoupper($request->plate_number),


                'front_photo' => $vehicleImages['front_photo'],


                'side_photo' => $vehicleImages['side_photo'],


                'back_photo' => $vehicleImages['back_photo'],


                'logbook_photo' => $logbook,


            ]);



        });



        // welcome email from the team: what happens next, the terms in short, how payment works
        // (App\Mail\RiderWelcome, sent from config('mail.team')); a mail problem never stops the application
        try {
            $rider = Rider::where('customer_id', Auth::guard('customer')->id())->first();
            \Illuminate\Support\Facades\Mail::to($validated['email'], $validated['name'])
                ->send(new \App\Mail\RiderWelcome($validated['name'], $rider?->rider_account, $validated['mpesa_number']));
        } catch (\Throwable $e) {
            Log::warning('Rider welcome email not sent', ['email' => $validated['email'], 'error' => $e->getMessage()]);
        }

        return redirect()
            ->route('hub.account.rider.index')
            ->with(
                'success',
                'Your rider application has been submitted. We will review it shortly. Check your email for the details.'
            );

    }

    private function generateRiderAccount()
    {

        /*
        |--------------------------------------------------------------------------
        | Reserved Rider Prefixes
        |--------------------------------------------------------------------------
        */

        $prefixes = [

            'Q', 'R', 'G', 'N', 'M', 'T', 'K', 'P', 'S', 'V',

        ];



        /*
        |--------------------------------------------------------------------------
        | Suffix Letters
        |--------------------------------------------------------------------------
        */

        $suffixes = [

            'A', 'B', 'C', 'D', 'E', 'F', 'G', 
            'H', 'J', 'K', 'L', 'M', 'N', 'P', 
            'Q', 'R', 'S', 'T','U', 'V', 'W', 
            'X', 'Y', 'Z',

        ];



        /*
        |--------------------------------------------------------------------------
        | Get Latest Rider Account
        |--------------------------------------------------------------------------
        */

        $lastRider = Rider::whereNotNull('rider_account')
            ->orderBy('id', 'desc')
            ->first();



        /*
        |--------------------------------------------------------------------------
        | First Rider
        |--------------------------------------------------------------------------
        */

        if (!$lastRider) {

            return 'R001A';

        }



        preg_match(
            '/([A-Z])(\d{3})([A-Z])/',
            $lastRider->rider_account,
            $matches
        );


        $prefix = $matches[1];

        $number = (int)$matches[2];

        $suffix = $matches[3];



        /*
        |--------------------------------------------------------------------------
        | Increase Number
        |--------------------------------------------------------------------------
        */

        $number++;



        /*
        |--------------------------------------------------------------------------
        | If Number exceeds 999
        |--------------------------------------------------------------------------
        */

        if ($number > 999) {


            $number = 1;


            $suffixIndex = array_search(
                $suffix,
                $suffixes
            );


            /*
            |--------------------------------------------------------------------------
            | Move to next suffix
            |--------------------------------------------------------------------------
            */

            if(isset($suffixes[$suffixIndex + 1])){


                $suffix = $suffixes[$suffixIndex + 1];


            } 
            
            else {


                /*
                |--------------------------------------------------------------------------
                | Suffix finished
                | Move to next prefix automatically
                |--------------------------------------------------------------------------
                */

                $prefixIndex = array_search(
                    $prefix,
                    $prefixes
                );



                if(isset($prefixes[$prefixIndex + 1])){


                    $prefix = $prefixes[$prefixIndex + 1];

                    $suffix = 'A';


                }
                else {


                    throw new \Exception(
                        'All rider account prefixes have been exhausted.'
                    );

                }

            }

        }



        return $prefix
            . str_pad(
                $number,
                3,
                '0',
                STR_PAD_LEFT
            )
            . $suffix;

    }



    public function pendingRequest()
    {
        $customer = Auth::guard('customer')->user();

        if (!$customer) {

            return response()->json([
                'success' => false,
                'message' => 'No customer logged in'
            ]);

        }


        $rider = Rider::where(
            'customer_id',
            $customer->id
        )->first();


        if (!$rider) {

            return response()->json([
                'success' => false,
                'message' => 'Rider profile not found'
            ]);

        }


        $request = DeliveryRiderRequest::with('delivery')
            ->where('rider_id', $rider->id)
            ->where('status', 'pending')
            // only a request the rider can still answer (an expired one used to come back on
            // every check and the card closed at once: "Expired")
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->latest()
            ->first();


        if (!$request) {

            return response()->json([
                'success' => false
            ]);

        }


        /*
        | The rider gets the full 15 seconds from the moment their phone or browser
        | first shows the offer, however long it took to reach them (a check every
        | few seconds, a slow network, the two servers' clocks). The business app's
        | rider search reads the same expires_at, so it waits for these 15 seconds.
        */
        if (\Illuminate\Support\Facades\Cache::add('rider-offer-seen.' . $request->id, 1, now()->addMinutes(10))) {
            $full = now()->addSeconds(15);
            if (!$request->expires_at || $request->expires_at->lt($full)) {
                $request->update(['expires_at' => $full]);
            }
        }


        /*
        |--------------------------------------------------------------------------
        | Make sure the delivery exists
        |--------------------------------------------------------------------------
        */

        if (!$request->delivery) {

            return response()->json([
                'success' => false,
                'message' => 'Delivery not found'
            ]);

        }


        return response()->json([

            'success' => true,

            'request' => [

                /*
                |--------------------------------------------------------------------------
                | Request ID
                |--------------------------------------------------------------------------
                */

                'id' =>
                    $request->id,


                /*
                |--------------------------------------------------------------------------
                | IMPORTANT:
                | Actual deliveries.id
                |--------------------------------------------------------------------------
                */

                'delivery_id' =>
                    $request->delivery_id,


                /*
                |--------------------------------------------------------------------------
                | Request status
                |--------------------------------------------------------------------------
                */

                'status' =>
                    $request->status,


                /*
                |--------------------------------------------------------------------------
                | Pickup details
                |--------------------------------------------------------------------------
                */

                'pickup_store' =>
                    $request->delivery->pickup_name,


                /*
                |--------------------------------------------------------------------------
                | Delivery distance
                |--------------------------------------------------------------------------
                */

                'distance' =>
                    $request->delivery->distance_km,


                /*
                |--------------------------------------------------------------------------
                | Delivery ETA
                |--------------------------------------------------------------------------
                */

                'eta' =>
                    $request->delivery->eta_minutes,


                /*
                |--------------------------------------------------------------------------
                | Expiry
                |--------------------------------------------------------------------------
                */

                'expires_at' =>
                    $request->expires_at,

                // seconds left by the server's clock (the phone's clock may be off)
                'expires_in' =>
                    $request->expires_at ? max(0, now()->diffInSeconds($request->expires_at, false)) : null,

                // for the request card: how far the shop is from the rider, the trip to the
                // customer, and the customer's area (no exact address before accepting)
                ...$this->requestDistances($request->delivery, $rider),

            ]

        ]);
    }


    /** distances for the request card (km, one decimal; null when a point is unknown) */
    private function requestDistances(Delivery $delivery, Rider $rider): array
    {
        $road = 1.3;   // straight line → roads, roughly, in town
        $km = fn (?float $m) => $m === null ? null : round($m * $road / 1000, 1);

        $pickup = $delivery->pickup_latitude && $delivery->pickup_longitude;
        $dropoff = $delivery->dropoff_latitude && $delivery->dropoff_longitude;

        $here = rescue(fn () => RiderLocation::where('rider_id', $rider->id)->latest('last_seen')->first(), null, false);
        $toShop = ($here && $pickup)
            ? $this->metersBetween((float) $here->latitude, (float) $here->longitude, (float) $delivery->pickup_latitude, (float) $delivery->pickup_longitude)
            : null;
        $trip = $delivery->distance_km !== null && $delivery->distance_km !== ''
            ? round((float) $delivery->distance_km, 1)
            : (($pickup && $dropoff) ? $km($this->metersBetween((float) $delivery->pickup_latitude, (float) $delivery->pickup_longitude, (float) $delivery->dropoff_latitude, (float) $delivery->dropoff_longitude)) : null);

        $area = rescue(function () use ($delivery) {
            $orderId = \App\Models\Customer\OrderBusiness::whereKey($delivery->order_id)->value('order_id');
            $place = $orderId ? \App\Models\Customer\OrderCustomerDetail::where('order_id', $orderId)->value('delivery_location') : null;
            // just the area: the last part of "County, Town > Place" style locations
            $place = trim((string) $place);
            if ($place === '') return null;
            $parts = preg_split('/\s*[>,]\s*/', $place);
            return end($parts) ?: $place;
        }, null, false);

        return [
            'to_pickup_km' => $km($toShop),
            'trip_km' => $trip,
            'total_km' => ($toShop !== null && $trip !== null) ? round($km($toShop) + $trip, 1) : null,
            'dropoff_area' => $area,
            'customer_name' => $delivery->customer_name ? strtok($delivery->customer_name, ' ') : null,
        ];
    }

    public function acceptDelivery($id)
    {

        $customer = Auth::guard('customer')->user();


        if (!$customer) {

            return response()->json([
                'success' => false,
                'message' => 'Not authenticated'
            ]);

        }



        $rider = Rider::where('customer_id', $customer->id)
            ->first();



        if (!$rider) {

            return response()->json([
                'success' => false,
                'message' => 'Rider not found'
            ]);

        }



        DB::transaction(function () use ($id, $rider, &$delivery) {


            /*
            |--------------------------------------------------------------------------
            | Find request
            |--------------------------------------------------------------------------
            */

            $request = DeliveryRiderRequest::where('id', $id)
                ->where('rider_id', $rider->id)
                ->where('status', 'pending')
                // not one that has run out (another rider may be asked by now)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->lockForUpdate()
                ->firstOrFail();



            /*
            |--------------------------------------------------------------------------
            | Update rider request
            |--------------------------------------------------------------------------
            */

            $request->update([

                'status' => 'accepted',

                'responded_at' => now()

            ]);



            /*
            |--------------------------------------------------------------------------
            | Assign delivery
            |--------------------------------------------------------------------------
            */

            $delivery = Delivery::where('id', $request->delivery_id)
                ->lockForUpdate()
                ->firstOrFail();



            $delivery->update([

                'rider_account' => $rider->rider_account,

                'dispatch_status' => 'assigned',

                'status' => 'rider_assigned',

                'assigned_at' => now()

            ]);



        });



        return response()->json([

            'success' => true,

            'message' => 'Delivery accepted'

        ]);

    }


    /**
     * Get the rider's currently active delivery.
     *
     * A delivery is considered active when it belongs to this rider
     * and has not been delivered, completed, or canceled.
     */

    /**
     * Where one of the rider's deliveries is up to (the delivery map checks this every few
     * seconds, e.g. to see when the shop has handed the order over).
     */
    public function deliveryState(Delivery $delivery)
    {
        $rider = $this->rider();
        abort_unless($rider && $delivery->rider_account === $rider->rider_account, 403);

        return response()->json([
            'success' => true,
            'id' => $delivery->id,
            'status' => $delivery->status,
            'arrived_shop_at' => $delivery->arrived_shop_at?->toIso8601String(),
            'picked_up_at' => $delivery->picked_up_at?->toIso8601String(),
            'delivered_at' => $delivery->delivered_at?->toIso8601String(),
        ]);
    }

    /**
     * The rider hands the order to the customer: the delivery is done.
     * Allowed once picked up (picked_up / on_transit) and within 300 m of the drop-off by the
     * rider's last reported position. Marks the shop's part of the order delivered, and the order
     * itself once every shop's part is delivered.
     */
    public function completeDelivery(Request $request, Delivery $delivery)
    {
        $nearMeters = 300;   // GPS on a phone can be 50–150 m off near buildings

        $rider = $this->rider();
        if (!$rider || $delivery->rider_account !== $rider->rider_account) {
            return response()->json(['success' => false, 'message' => 'This delivery is not assigned to you.'], 403);
        }

        if (in_array($delivery->status, ['delivered', 'completed'], true)) {
            return response()->json(['success' => true, 'message' => 'Already delivered.', 'status' => $delivery->status]);
        }

        if (!in_array($delivery->status, ['picked_up', 'on_transit', 'delivering'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Pick the order up before delivering it.',
                'status' => $delivery->status,
            ], 422);
        }

        // close enough to the customer (by the last position the phone sent)
        $here = RiderLocation::where('rider_id', $rider->id)->latest('last_seen')->first();
        if ($here && $delivery->dropoff_latitude && $delivery->dropoff_longitude) {
            $meters = $this->metersBetween((float) $here->latitude, (float) $here->longitude, (float) $delivery->dropoff_latitude, (float) $delivery->dropoff_longitude);
            if ($meters > $nearMeters) {
                return response()->json([
                    'success' => false,
                    'message' => 'You are about ' . ($meters >= 1000 ? round($meters / 1000, 1) . ' km' : round($meters) . ' m') . ' from the drop-off. Get closer to deliver.',
                    'distance_m' => round($meters),
                ], 422);
            }
        }

        DB::connection($delivery->getConnectionName())->transaction(function () use ($delivery) {
            $now = now();

            $delivery->update(['status' => 'delivered', 'delivered_at' => $now]);

            // the shop's part of the order (deliveries.order_id = order_businesses.id)
            $part = \App\Models\Customer\OrderBusiness::whereKey($delivery->order_id)->first();
            if ($part) {
                $part->update(['status' => 'delivered', 'delivered_at' => $part->delivered_at ?? $now]);

                // the whole order, once every shop's part has been delivered
                $open = \App\Models\Customer\OrderBusiness::where('order_id', $part->order_id)->whereNull('delivered_at')->exists();
                if (!$open) {
                    \App\Models\Customer\Order::whereKey($part->order_id)->update(['status' => 'delivered', 'completed_at' => $now]);
                }
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Delivered. Well done!',
            'status' => 'delivered',
        ]);
    }

    /** straight-line distance in metres */
    private function metersBetween(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * atan2(sqrt($a), sqrt(1 - $a));
    }

    public function activeDelivery()
    {
        $rider = $this->rider();


        /*
        |--------------------------------------------------------------------------
        | Find rider's active delivery
        |--------------------------------------------------------------------------
        */

        $delivery = Delivery::where(
            'rider_account',
            $rider->rider_account
        )
        ->whereNotIn(
            'status',
            [
                'delivered',
                'completed',
                'canceled'
            ]
        )
        ->latest('assigned_at')
        ->first();


        /*
        |--------------------------------------------------------------------------
        | No active delivery
        |--------------------------------------------------------------------------
        */

        if (!$delivery) {

            return response()->json([

                'success' =>
                    true,

                'active' =>
                    false,

                'delivery' =>
                    null

            ]);

        }


        /*
        |--------------------------------------------------------------------------
        | Active delivery
        |--------------------------------------------------------------------------
        */

        return response()->json([

            'success' =>
                true,

            'active' =>
                true,

            'delivery' => [

                'id' =>
                    $delivery->id,

                'status' =>
                    $delivery->status,

                'delivery_number' =>
                    $delivery->delivery_number,

            ],

            'navigate_url' =>
                url('/hub/navigate/' . $delivery->id)

        ]);

    }


    public function arrivedAtShop(Request $request, Delivery $delivery)
    {
        /*
        |--------------------------------------------------------------------------
        | Configuration
        |--------------------------------------------------------------------------
        */

        $arrivalRadiusMeters = 100;


        /*
        |--------------------------------------------------------------------------
        | Authenticated Rider
        |--------------------------------------------------------------------------
        */

        $rider = $this->rider();


        if (!$rider) {

            return response()->json([
                'success' => false,
                'message' => 'Rider account not found.'
            ], 403);
        }


        /*
        |--------------------------------------------------------------------------
        | Authorization
        |--------------------------------------------------------------------------
        */

        if (
            $delivery->rider_account !==
            $rider->rider_account
        ) {

            return response()->json([
                'success' => false,
                'message' => 'This delivery is not assigned to you.'
            ], 403);
        }


        /*
        |--------------------------------------------------------------------------
        | Delivery State Guard
        |--------------------------------------------------------------------------
        |
        | According to the deliveries migration:
        |
        | rider_assigned
        |      ↓
        | rider_arrived_shop
        |
        */

        if (
            $delivery->status !==
            'rider_assigned'
        ) {

            /*
            * Idempotent response if the rider
            * has already been marked as arrived.
            */

            if (
                $delivery->status ===
                'rider_arrived_shop'
            ) {

                return response()->json([
                    'success' => true,
                    'message' => 'Rider is already at the shop.',
                    'status' => $delivery->status,
                    'arrived_shop_at' =>
                        $delivery->arrived_shop_at
                            ? $delivery->arrived_shop_at
                                ->toIso8601String()
                            : null,
                ]);
            }


            return response()->json([
                'success' => false,
                'message' =>
                    'This delivery cannot be marked as arrived.',
                'current_status' =>
                    $delivery->status
            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Validate Pickup Coordinates
        |--------------------------------------------------------------------------
        */

        $pickupLatitude =
            (float) $delivery->pickup_latitude;

        $pickupLongitude =
            (float) $delivery->pickup_longitude;


        if (
            !is_finite($pickupLatitude) ||
            !is_finite($pickupLongitude)
        ) {

            Log::error(
                "Invalid pickup coordinates for Delivery ID {$delivery->id}.",
                [
                    'pickup_latitude' =>
                        $delivery->pickup_latitude,

                    'pickup_longitude' =>
                        $delivery->pickup_longitude,
                ]
            );


            return response()->json([
                'success' => false,
                'message' =>
                    'Shop location is unavailable.'
            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Latest Rider Location
        |--------------------------------------------------------------------------
        */

        $riderLocation =
            RiderLocation::where(
                'rider_id',
                $rider->id
            )
            ->latest('last_seen')
            ->first();


        if (!$riderLocation) {

            return response()->json([
                'success' => false,
                'message' =>
                    'Rider location is unavailable. Please wait for GPS to update.'
            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Validate Rider Coordinates
        |--------------------------------------------------------------------------
        */

        $riderLatitude =
            (float) $riderLocation->latitude;

        $riderLongitude =
            (float) $riderLocation->longitude;


        if (
            !is_finite($riderLatitude) ||
            !is_finite($riderLongitude)
        ) {

            return response()->json([
                'success' => false,
                'message' =>
                    'Valid rider location is unavailable.'
            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Calculate Distance
        |--------------------------------------------------------------------------
        |
        | Haversine formula.
        |
        */

        $earthRadiusMeters = 6371000;


        $latitudeDifference =
            deg2rad(
                $pickupLatitude -
                $riderLatitude
            );


        $longitudeDifference =
            deg2rad(
                $pickupLongitude -
                $riderLongitude
            );


        $riderLatitudeRadians =
            deg2rad(
                $riderLatitude
            );


        $pickupLatitudeRadians =
            deg2rad(
                $pickupLatitude
            );


        $a =
            sin(
                $latitudeDifference / 2
            ) ** 2
            +
            cos(
                $riderLatitudeRadians
            )
            *
            cos(
                $pickupLatitudeRadians
            )
            *
            sin(
                $longitudeDifference / 2
            ) ** 2;


        $c =
            2 *
            atan2(
                sqrt($a),
                sqrt(1 - $a)
            );


        $distanceMeters =
            $earthRadiusMeters * $c;


        $distanceMeters =
            round(
                $distanceMeters,
                2
            );


        /*
        |--------------------------------------------------------------------------
        | Arrival Radius Guard
        |--------------------------------------------------------------------------
        */

        if (
            $distanceMeters >
            $arrivalRadiusMeters
        ) {

            return response()->json([
                'success' => false,
                'message' =>
                    'You are not close enough to the shop yet.',
                'distance' =>
                    round($distanceMeters),
                'required_distance' =>
                    $arrivalRadiusMeters,
            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Register Arrival
        |--------------------------------------------------------------------------
        */

        try {

            DB::connection('customer')
                ->transaction(function () use ($delivery) {

                    $delivery->refresh();


                    /*
                    * Protect against simultaneous requests.
                    */

                    if (
                        $delivery->status !==
                        'rider_assigned'
                    ) {
                        return;
                    }


                    $delivery->update([

                        'status' =>
                            'rider_arrived_shop',

                        'arrived_shop_at' =>
                            now(),

                    ]);
                });


            /*
            |--------------------------------------------------------------------------
            | Reload Persisted Delivery
            |--------------------------------------------------------------------------
            */

            $delivery->refresh();


            /*
            |--------------------------------------------------------------------------
            | Final State Check
            |--------------------------------------------------------------------------
            */

            if (
                $delivery->status !==
                'rider_arrived_shop'
            ) {

                return response()->json([
                    'success' => false,
                    'message' =>
                        'The delivery status changed before arrival could be registered.',
                    'current_status' =>
                        $delivery->status,
                ], 409);
            }


            /*
            |--------------------------------------------------------------------------
            | Success
            |--------------------------------------------------------------------------
            */

            return response()->json([

                'success' =>
                    true,

                'message' =>
                    'Rider has arrived at the shop.',

                'status' =>
                    $delivery->status,

                'arrived_shop_at' =>
                    $delivery->arrived_shop_at
                        ? $delivery->arrived_shop_at
                            ->toIso8601String()
                        : null,

                'distance' =>
                    round($distanceMeters),

            ]);


        } catch (\Throwable $e) {

            Log::error(
                "Failed to register rider arrival for Delivery ID {$delivery->id}.",
                [
                    'error' =>
                        $e->getMessage(),

                    'rider_id' =>
                        $rider->id,

                    'rider_account' =>
                        $rider->rider_account,

                    'delivery_id' =>
                        $delivery->id,
                ]
            );


            return response()->json([
                'success' => false,
                'message' =>
                    'An error occurred while updating arrival status.'
            ], 500);
        }
    }


    public function pickupDelivery(Request $request, Delivery $delivery)
    {
        /*
        |--------------------------------------------------------------------------
        | Get authenticated rider
        |--------------------------------------------------------------------------
        */
        $rider = $this->rider();


        /*
        |--------------------------------------------------------------------------
        | Make sure this delivery belongs to this rider
        |--------------------------------------------------------------------------
        */
        if (
            $delivery->rider_account !==
            $rider->rider_account
        ) {

            return response()->json([
                'success' => false,
                'message' => 'This delivery is not assigned to you.',
            ], 403);
        }


        /*
        |--------------------------------------------------------------------------
        | The shop must have handed the order over (waiting_pickup)
        |--------------------------------------------------------------------------
        */
        if (
            strtolower($delivery->status) !==
            'waiting_pickup'
        ) {

            return response()->json([
                'success' => false,
                'message' => 'This delivery cannot be picked up in its current status.',
                'status' => $delivery->status,
            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Optional rider location
        |--------------------------------------------------------------------------
        */
        $latitude =
            $request->input('latitude');

        $longitude =
            $request->input('longitude');


        /*
        |--------------------------------------------------------------------------
        | Update delivery
        |--------------------------------------------------------------------------
        |
        | waiting_pickup
        |      ↓
        | picked_up
        |
        */
        DB::transaction(function () use (
            $delivery,
            $latitude,
            $longitude
        ) {

            $delivery->status =
                'picked_up';

            $delivery->picked_up_at =
                now();


            /*
            * Store the rider's current location
            * only if it was supplied.
            *
            * This is optional and does not require
            * additional columns in deliveries.
            */
            $delivery->save();
        });


        /*
        |--------------------------------------------------------------------------
        | Refresh model
        |--------------------------------------------------------------------------
        */
        $delivery->refresh();


        /*
        |--------------------------------------------------------------------------
        | Return updated delivery state
        |--------------------------------------------------------------------------
        */
        return response()->json([

            'success' => true,

            'message' =>
                'Delivery picked up successfully.',

            'status' =>
                $delivery->status,

            'delivery' => [

                'id' =>
                    $delivery->id,

                'delivery_number' =>
                    $delivery->delivery_number,

                'status' =>
                    $delivery->status,

                'picked_up_at' =>
                    optional(
                        $delivery->picked_up_at
                    )->toISOString(),

                'dropoff_latitude' =>
                    $delivery->dropoff_latitude,

                'dropoff_longitude' =>
                    $delivery->dropoff_longitude,

            ],
        ]);
    }

    
    public function startDelivery(Request $request, Delivery $delivery)
    {
        $rider = $this->rider();

        /*
        * Make sure this delivery belongs to
        * the currently authenticated rider.
        */
        if ($delivery->rider_account !== $rider->rider_account) {
            return response()->json([
                'success' => false,
                'message' => 'This delivery is not assigned to you.',
            ], 403);
        }

        /*
        * Delivery can only be started after
        * the rider has picked it up.
        */
        if ($delivery->status !== 'picked_up') {
            return response()->json([
                'success' => false,
                'message' => 'Delivery can only be started after pickup.',
                'status' => $delivery->status,
            ], 422);
        }

        /*
        * Update delivery status.
        */
        $delivery->status = 'on_transit';
        $delivery->save();

        return response()->json([
            'success' => true,
            'message' => 'Delivery started successfully.',
            'status' => $delivery->status,

            'delivery' => [
                'id' => $delivery->id,
                'delivery_number' => $delivery->delivery_number,

                'dropoff_latitude' =>
                    $delivery->dropoff_latitude,

                'dropoff_longitude' =>
                    $delivery->dropoff_longitude,

                'customer_name' =>
                    $delivery->customer_name,

                'customer_phone' =>
                    $delivery->customer_phone,
            ],
        ]);
    }
}
