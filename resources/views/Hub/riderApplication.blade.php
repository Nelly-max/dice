@extends('layouts.hub')

@section('content')

<div class="hub-content hub-form no-sidebar fullground">

    {{-- photos are resized in the browser before sending (resources/js/upload-shrink.js) --}}
    <form action="{{ route('hub.account.rider.apply') }}"
          method="POST"
          enctype="multipart/form-data"
          data-shrink-images
          data-notify-loading="Submitting your application…">

        @csrf

        {{-- success message appears as a toast (partials/notify-flash) --}}

        {{-- errors: a short summary here, each message above its own field --}}
        @include('partials.form-errors')


        <div class="hub-dash">
            <div class="left">
    
                <div class="account-details">
    
                    @include('partials.Hub.page-hero', [
                        'back' => route('hub.account.rider.index'),
                        'tone' => 'rider',
                        'icon' => 'fa-solid fa-motorcycle',
                        'title' => 'Become a Smart Market rider',
                        'text' => 'Deliver orders from shops near you and get paid to your M-Pesa. It takes about 5 minutes.',
                        'steps' => ['Your details', 'Vehicle', 'Area', 'Documents'],
                    ])
    
    
                    <!-- PERSONAL DETAILS -->
                    <div class="account-detail">
    
                        <h1 class="sub-heading">Personal Details</h1>
    
    
                        <span>
                            <h4>Name</h4>
    
                            <div class="required-input">
                                <input type="text"
                                       name="name"
                                       value="{{ old('name') }}"
                                       placeholder="Your Name"
                                       required>
    
                                <h6 class="required">*</h6>
                            </div>
                        </span>
    
    
                        <span>
                            <h4>Phone</h4>
    
                            <div class="required-input">
                                <input type="text"
                                       name="phone"
                                       value="{{ old('phone') }}"
                                       class="mobile-number"
                                       placeholder="eg. 0701234567"
                                       required>
    
                                <h6 class="required">*</h6>
                            </div>
                        </span>
    
    
                        <span>
                            <h4>Email</h4>
    
                            <div class="required-input">
                                <input type="email"
                                       name="email"
                                       value="{{ old('email') }}"
                                       placeholder="eg. myname@gmail.com"
                                       required>
    
                                <h6 class="required">*</h6>
                            </div>
                        </span>
    
    
                        <span>
                            <h4>ID Number</h4>
    
                            <div class="required-input">
                                <input type="text"
                                       name="national_id"
                                       value="{{ old('national_id') }}"
                                       placeholder="National ID No."
                                       required>
    
                                <h6 class="required">*</h6>
                            </div>
                        </span>
    
    
                        <span>
                            <h4>Licence No.</h4>
    
                            <div class="required-input">
                                <input type="text"
                                    name="license_number"
                                    value="{{ old('license_number') }}"
                                    placeholder="your driver's licence no.">
                            </div>
    
                        </span>
    
    
                        <span>
                            <h4>Date Of Birth</h4>
    
                            <input type="date"
                                   name="date_of_birth"
                                   value="{{ old('date_of_birth') }}"
                                   class="custom-date-picker"
                                   min="{{ now()->subYears(80)->format('Y-m-d') }}"
                                   max="{{ now()->subYears(18)->format('Y-m-d') }}">
    
                        </span>
    
    
                    </div>
    
    
    
                    <!-- PAYMENT INFORMATION -->
                    <div class="account-detail">
    
                        <h4 class="sub-heading">
                            Payment Information
                        </h4>
    
    
                        <span>
                            <h4>Mpesa Number</h4>
    
                            <div class="required-input">
    
                                <input type="text"
                                       name="mpesa_number"
                                       value="{{ old('mpesa_number') }}"
                                       class="mobile-number"
                                       placeholder="Mpesa Number">
    
                                <h6 class="required">*</h6>
    
                            </div>
    
                        </span>
    
    
                    </div>
    
    
    
    
                    <!-- VEHICLE DETAILS -->
                    <div class="account-detail">
    
                        <h4 class="sub-heading">
                            Vehicle Details
                        </h4>
    
    
    
                        <span>
    
                            <h4>Plate Number</h4>
    
                            <div class="required-input">
    
                                <input type="text"
                                    name="plate_number"
                                    value="{{ old('plate_number') }}"
                                    placeholder="Vehicle Plate Number"
                                    oninput="this.value = this.value.toUpperCase()"
                                    required>

                                <h6 class="required">*</h6>
    
                            </div>
    
                        </span>    
    
                        <span>
    
                            <h4>Vehicle Make</h4>
    
                            <div class="required-input">
    
                                <input type="text"
                                    name="vehicle_make"
                                    value="{{ old('vehicle_make') }}"
                                    placeholder="eg. Honda (optional)">
    
                            </div>
    
                        </span>
    
    
    
    
                        <span>
    
                            <h4>Vehicle Model</h4>
    
                            <div class="required-input">
    
                                <input type="text"
                                    name="vehicle_model"
                                    value="{{ old('vehicle_model') }}"
                                    placeholder="eg. Boxer 150 (optional)">    
                            </div>
    
                        </span>
    
    
    
    
                        <span>
    
                            <h4>Vehicle Type</h4>
    
    
                            <select name="vehicle_type" required>
    
                                <option value="">
                                    Select Vehicle Type
                                </option>
    
    
                                <option value="motorcycle"
                                    {{ old('vehicle_type') == 'motorcycle' ? 'selected' : '' }}>
                                    Motorcycle
                                </option>
    
    
                                <!-- <option value="car"
                                    {{ old('vehicle_type') == 'car' ? 'selected' : '' }}>
                                    Car
                                </option>     -->
    
                            </select>  
    
                        </span>
    
    
                    </div>
    
    
                    <!-- LOCALITY DETAILS -->
                    <div class="account-detail">
    
                        <h4 class="sub-heading">
                            Your locality
                        </h4>
    
    
    
                        <span>
    
                            <h4>County</h4>
    
                            <div class="required-input">
    
                                {{-- County --}}
                                @include('partials.Hub.picker', ['name' => 'county_id', 'label' => 'County', 'options' => $counties, 'value' => old('county_id'), 'required' => true])
                                <h6 class="required">*</h6>
    
                            </div>
    
                        </span>

                        
                        
    
    
    
                        <span>
    
                            <h4>Town</h4>
    
                            <div class="required-input">
                                {{-- Town --}}
                                @include('partials.Hub.picker', ['name' => 'town_id', 'label' => 'Town', 'options' => [], 'value' => old('town_id'), 'required' => false])
                                <h6 class="required">*</h6>
    
                            </div>
    
                        </span>
    
    
    
    
                        <span>
    
                            <h4>Place</h4>

                            <div class="required-input">
                                {{-- Place --}}
                                @include('partials.Hub.picker', ['name' => 'place_id', 'label' => 'Place', 'options' => [], 'value' => old('place_id')])
                                <h6 class="required">*</h6>
                            </div>
    
    
                        </span>
    
    
                    </div>
    
    
                </div>
    
            </div>
    
    
            <div class="right">
    
                <div class="account-details">
    
                    <!-- Upload sections continue in Part 2 -->
                                     <!-- PASSPORT PHOTO -->
                    <div class="account-detail">
    
                        <h4 class="sub-heading">
                            Upload Documents
                        </h4>
    
                        <h4 class="head">
                            Passport
                        </h4>
    
    
                        <div class="uploads">
    
                            <span>
    
                                <h4>
                                    Passport size photo
                                </h4>
    
    
                                <label class="file-select"
                                       data-storage="passport_photo">
    
                                    <i class="fa-regular fa-image"></i>
    
                                    <h6>
                                        passport
                                    </h6>
    
    
                                    <input type="file"
                                           name="passport_photo"
                                           accept="image/*"
                                           required>
    
                                </label>
    
    
                            </span>
    
    
                        </div>
    
    
                    </div>
    
    
    
    
                    <!-- NATIONAL ID -->
                    <div class="account-detail">
    
    
                        <h4 class="head">
                            National Identification
                        </h4>
    
    
                        <div class="uploads">
    
    
                            <span>
    
    
                                <div class="required-input">
    
                                    <h4>
                                        National ID (front)
                                    </h4>
    
                                    <h6 class="required">
                                        *
                                    </h6>
    
                                </div>
    
    
                                <label class="file-select"
                                       data-storage="id_front">
    
    
                                    <i class="fa-regular fa-image"></i>
    
    
                                    <h6>
                                        National ID (front)
                                    </h6>
    
    
                                    <input type="file"
                                           name="id_front_photo"
                                           accept="image/*"
                                           required>
    
    
                                </label>
    
    
                            </span>
    
    
    
    
    
                            <span>
    
    
                                <div class="required-input">
    
                                    <h4>
                                        National ID (back)
                                    </h4>
    
                                    <h6 class="required">
                                        *
                                    </h6>
    
                                </div>
    
    
                                <label class="file-select"
                                       data-storage="id_back">
    
    
                                    <i class="fa-regular fa-image"></i>
    
    
                                    <h6>
                                        National ID (back)
                                    </h6>
    
    
                                    <input type="file"
                                           name="id_back_photo"
                                           accept="image/*"
                                           required>
    
    
                                </label>
    
    
                            </span>
    
    
                        </div>
    
    
                    </div>
    
    
    
    
    
                    <!-- LICENCE PHOTO -->
                    <div class="account-detail">
    
    
                        <h4 class="head">
                            Driver's Licence
                        </h4>
    
    
                        <div class="uploads">
    
    
                            <span>
    
                                <h4>
                                    Licence Photo
                                </h4>
    
    
                                <label class="file-select"
                                       data-storage="license_photo">
    
    
                                    <i class="fa-regular fa-image"></i>
    
    
                                    <h6>
                                        Licence
                                    </h6>
    
    
                                    <input type="file"
                                           name="license_photo"
                                           accept="image/*">
    
    
                                </label>
    
    
                            </span>
    
    
                        </div>
    
    
                    </div>
    
    
    
    
    
    
                    <!-- VEHICLE PHOTOS -->
                    <div class="account-detail">
    
    
                        <h4 class="head">
                            Vehicle Photos
                        </h4>
    
    
                        <div class="uploads">
    
    
                            <span>
    
    
                                <div class="required-input">
    
                                    <h4>
                                        Vehicle (front)
                                    </h4>
    
                                    <h6 class="required">
                                        *
                                    </h6>
    
                                </div>
    
    
                                <label class="file-select"
                                       data-storage="front_photo">
    
    
                                    <i class="fa-regular fa-image"></i>
    
    
                                    <h6>
                                        Vehicle Front
                                    </h6>
    
    
                                    <input type="file"
                                           name="front_photo"
                                           accept="image/*"
                                           required>
    
    
                                </label>
    
    
                            </span>
    
    
    
    
    
                            <span>
    
    
                                <div class="required-input">
    
                                    <h4>
                                        Vehicle (side)
                                    </h4>
    
                                    <h6 class="required">
                                        *
                                    </h6>
    
                                </div>
    
    
                                <label class="file-select"
                                       data-storage="side_photo">
    
    
                                    <i class="fa-regular fa-image"></i>
    
    
                                    <h6>
                                        Vehicle Side
                                    </h6>
    
    
                                    <input type="file"
                                           name="side_photo"
                                           accept="image/*"
                                           required>
    
    
                                </label>
    
    
                            </span>
    
    
    
    
    
                            <span>
    
    
                                <div class="required-input">
    
                                    <h4>
                                        Vehicle (back)
                                    </h4>
    
                                    <h6 class="required">
                                        *
                                    </h6>
    
                                </div>
    
    
                                <label class="file-select"
                                       data-storage="back_photo">
    
    
                                    <i class="fa-regular fa-image"></i>
    
    
                                    <h6>
                                        Vehicle Back
                                    </h6>
    
    
                                    <input type="file"
                                           name="back_photo"
                                           accept="image/*"
                                           required>
    
    
                                </label>
    
    
                            </span>
    
    
                        </div>
    
    
                    </div>
    
    
    
    
    
    
    
                    <!-- LOGBOOK -->
                    <div class="account-detail">
    
    
                        <h4 class="head">
                            Vehicle Logbook
                        </h4>
    
    
                        <div class="uploads">
    
    
                            <span>
    
    
                                <h4>
                                    Vehicle Logbook
                                </h4>
    
    
                                <label class="file-select"
                                       data-storage="logbook_photo">
    
    
                                    <i class="fa-regularly fa-image"></i>
    
    
                                    <h6>
                                        Logbook
                                    </h6>
    
    
                                    <input type="file"
                                           name="logbook_photo"
                                           accept="image/*">
    
    
                                </label>
    
    
                            </span>
    
    
                        </div>
    
    
                    </div>
    
    
    
                </div>
    
    
            </div>
        </div>

        {{-- earnings and the rider terms: must be agreed to before applying (accept_terms) --}}
        <section class="rt" aria-labelledby="rtTitle">
            <div class="rt-head">
                <i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i>
                <div>
                    <h2 id="rtTitle">Earnings and rider terms</h2>
                    <p>Please read this before you apply.</p>
                </div>
            </div>

            <div class="rt-fee">
                <div class="rt-fee-num"><b>10%</b><small>service fee</small></div>
                <p>
                    Smart Market deducts a <strong>10% service fee</strong> from the delivery fee of <strong>every delivery you complete</strong>.
                    You keep <strong>90%</strong>, paid to the M-Pesa number on your rider account.
                    <em>Example: on a KES 200 delivery fee you receive KES 180.</em>
                </p>
            </div>

            <ul class="rt-list">
                <li>Your details, ID, licence and vehicle documents must be true and kept up to date.</li>
                <li>Only accept deliveries you can complete, and handle every order with care.</li>
                <li>Confirm a delivery only after the customer has received the order.</li>
                <li>Keep customers' and shops' details private and use them only for the delivery.</li>
                <li>Follow traffic laws and ride safely.</li>
                <li>Accounts can be suspended for fraud, misconduct or repeated complaints.</li>
            </ul>

            <label class="rt-agree">
                <input type="checkbox" name="accept_terms" value="1" required @checked(old('accept_terms'))>
                <b class="rt-box" aria-hidden="true"><i class="fa-solid fa-check"></i></b>
                <div>
                    I have read and agree to the rider terms above, including the <strong>10% service fee on every delivery</strong>,
                    and the <a href="{{ url('/terms') }}" target="_blank" rel="noopener">Terms and Conditions</a>.
                </div>
            </label>
            @error('accept_terms')<p class="rt-error" role="alert">{{ $message }}</p>@enderror
        </section>

        <div class="button submit-data">
            <button type="submit"
                    id="submit-application">
                Apply
            </button>
        </div>

    </form>
</div>


@endsection