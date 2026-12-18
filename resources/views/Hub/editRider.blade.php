```blade
@extends('layouts.hub')

@section('content')

<div class="hub-content hub-form hub-dash no-sidebar fullground">

    <form
        action="{{ route('hub.account.rider.update') }}"
        method="POST"
        id="riderUpdateForm"
    >
        @csrf
        @method('PUT')

        <div class="left">

            <div class="account-details">

                {{-- HEADER --}}
                @include('partials.Hub.page-hero', [
                    'back' => route('hub.account.rider.index'),
                    'tone' => 'rider',
                    'icon' => 'fa-solid fa-user-pen',
                    'title' => 'Edit your rider profile',
                    'text' => 'Keep your details, locality and M-Pesa number up to date so payouts and nearby deliveries reach you.',
                ])


                {{-- PERSONAL DETAILS --}}
                <div class="account-detail">

                    <h1 class="sub-heading">Personal Details</h1>


                    {{-- NAME --}}
                    <span>

                        <h4>Name</h4>

                        <div class="required-input">

                            <input
                                type="text"
                                name="name"
                                value="{{ old('name', $rider->name ?? '') }}"
                                placeholder="Your Name"
                                maxlength="50"
                                pattern="[A-Za-z0-9 ]{1,50}"
                                title="Name can only contain letters, numbers and spaces."
                                oninput="this.value = this.value.replace(/[^A-Za-z0-9 ]/g, '').slice(0, 50);"
                                required
                            >

                            <h6 class="required">*</h6>

                        </div>

                    </span>


                    {{-- PHONE --}}
                    <span>

                        <h4>Phone</h4>

                        <div class="required-input">

                            <input
                                type="text"
                                name="phone"
                                value="{{ old('phone', $rider->phone ?? '') }}"
                                class="mobile-number"
                                placeholder="eg. 0701234567"
                                required
                            >

                            <h6 class="required">*</h6>

                        </div>

                    </span>


                    {{-- EMAIL --}}
                    <span>

                        <h4>Email</h4>

                        <div class="required-input">

                            <input
                                type="email"
                                name="email"
                                value="{{ old('email', $rider->email ?? '') }}"
                                placeholder="eg. myname@gmail.com"
                                maxlength="255"
                                required
                            >

                            <h6 class="required">*</h6>

                        </div>

                    </span>


                    {{-- NATIONAL ID --}}
                    <span>

                        <h4>ID Number</h4>

                        <div class="required-input">

                            <input
                                type="text"
                                name="national_id"
                                value="{{ old('national_id', $rider->national_id ?? '') }}"
                                placeholder="National ID No."
                                maxlength="20"
                                required
                            >

                            <h6 class="required">*</h6>

                        </div>

                    </span>


                    {{-- LICENCE NUMBER --}}
                    <span>

                        <h4>Licence No.</h4>

                        <div class="required-input">

                            <input
                                type="text"
                                name="license_number"
                                value="{{ old('license_number', $rider->license_number ?? '') }}"
                                placeholder="Your driver's licence no."
                                maxlength="50"
                            >

                        </div>

                    </span>


                    {{-- DATE OF BIRTH --}}
                    <span>

                        <h4>Date Of Birth</h4>

                        <input
                            type="date"
                            name="date_of_birth"
                            class="custom-date-picker"
                            value="{{ old('date_of_birth', $rider->date_of_birth?->format('Y-m-d')) }}"
                            min="{{ now()->subYears(80)->format('Y-m-d') }}"
                            max="{{ now()->subYears(18)->format('Y-m-d') }}"
                            required
                        >

                    </span>

                </div>


                {{-- PAYMENT INFORMATION --}}
                <div class="account-detail">

                    <h4 class="sub-heading">Payment Information</h4>


                    {{-- MPESA --}}
                    <span>

                        <h4>Mpesa Number</h4>

                        <div class="required-input">

                            <input
                                type="text"
                                name="mpesa_number"
                                value="{{ old('mpesa_number', $rider->mpesa_number ?? '') }}"
                                class="mobile-number"
                                placeholder="Mpesa Number"
                                required
                            >

                            <h6 class="required">*</h6>

                        </div>

                    </span>

                </div>


                {{-- LOCALITY --}}
                <div class="account-detail">

                    <h4 class="sub-heading">Your locality</h4>

                    <span>
                        <h4>County</h4>
                        <div class="required-input">
                            @include('partials.Hub.picker', ['name' => 'county_id', 'label' => 'County', 'options' => $counties, 'value' => old('county_id', $rider->county_id ?? ''), 'required' => true])
                            <h6 class="required">*</h6>
                        </div>
                    </span>

                    <span>
                        <h4>Town</h4>
                        <div class="required-input">
                            {{-- towns and places are loaded for the chosen county / town (resources/js/select.js) --}}
                            @include('partials.Hub.picker', ['name' => 'town_id', 'label' => 'Town', 'options' => [], 'value' => old('town_id', $rider->town_id ?? ''), 'required' => false])
                            <h6 class="required">*</h6>
                        </div>
                    </span>

                    <span>
                        <h4>Place</h4>
                        <div class="required-input">
                            @include('partials.Hub.picker', ['name' => 'place_id', 'label' => 'Place', 'options' => [], 'value' => old('place_id', $rider->place_id ?? '')])
                        </div>
                    </span>

                </div>


                {{-- SUBMIT --}}
                <div class="button submit-data">

                    <button
                        type="submit"
                        id="submit-application"
                    >
                        Update Details
                    </button>

                </div>

            </div>

        </div>

        <div class="right">
        </div>

    </form>

</div>

@endsection
```
