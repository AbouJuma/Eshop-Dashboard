@extends('layouts.app')
@php($isEdit = $user->exists)
@section('title', $isEdit ? 'Edit App Account' : 'Add App Account')

@section('content')
<section class="content-header">
    <h1>{{ $isEdit ? 'Edit app account' : 'Add app account (mechanic, admin…)' }}</h1>
</section>

<section class="content">
    <form method="POST" action="{{ $isEdit ? route('mobile-admins.update', $user->id) : route('mobile-admins.store') }}" autocomplete="off">
        @csrf
        @if($isEdit) @method('PUT') @endif

        @component('components.widget', ['class' => 'box-primary'])
            @if($errors->any())
                <div class="alert alert-danger">
                    <ul style="margin:0">
                        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                    </ul>
                </div>
            @endif

            <div class="row">
                <div class="col-md-6 form-group">
                    <label>First name *</label>
                    <input type="text" name="first_name" class="form-control" required value="{{ old('first_name', $user->first_name) }}">
                </div>
                <div class="col-md-6 form-group">
                    <label>Last name</label>
                    <input type="text" name="last_name" class="form-control" value="{{ old('last_name', $user->last_name) }}">
                </div>
                <div class="col-md-6 form-group">
                    <label>Phone <small class="text-muted">(shown to customers on roadside jobs)</small></label>
                    <input type="text" name="contact_no" class="form-control" maxlength="15" placeholder="2557XXXXXXXX" value="{{ old('contact_no', $user->contact_no) }}">
                </div>
                <div class="col-md-6 form-group">
                    <label>Email</label>
                    <input type="email" name="email" class="form-control" value="{{ old('email', $user->email) }}">
                </div>
                <div class="col-md-6 form-group">
                    <label>Username * <small class="text-muted">(used to sign in to the app)</small></label>
                    <input type="text" name="username" class="form-control" required value="{{ old('username', $user->username) }}">
                </div>
                @php($catalogue = \App\Models\AppRole::PERMISSIONS)
                @php($legacyDefault = $user->exists && $user->hasRole(\App\Http\Middleware\MobileAdmin::mechanicRoleName($user->business_id)) ? 'Mechanic' : ($user->exists ? 'App Admin' : 'Mechanic'))
                @php($currentRole = (int) old('app_role_id', $user->app_role_id ?: optional($roles->firstWhere('name', $legacyDefault))->id))
                <div class="col-md-12 form-group">
                    <label>Role in the app * <small class="text-muted">— <a href="{{ route('app-roles.index') }}" target="_blank">manage roles &amp; permissions</a></small></label>
                    @if($user->exists && $user->hasRole('Admin#'.$user->business_id))
                        <p class="text-muted" style="margin:0 0 6px">This is a portal admin: they always have every permission in the app.</p>
                    @endif
                    <div class="row">
                        @foreach($roles as $role)
                            <div class="col-sm-6 col-md-4">
                                <label style="font-weight: normal; display: block; border: 1px solid #ddd; border-radius: 8px; padding: 10px 12px; cursor: pointer; min-height: 110px;">
                                    <input type="radio" name="app_role_id" value="{{ $role->id }}" {{ $currentRole === $role->id ? 'checked' : '' }} required>
                                    <strong>{{ $role->name }}</strong><br>
                                    @if($role->description)<small class="text-muted">{{ $role->description }}</small><br>@endif
                                    <small>
                                        @forelse(\App\Models\AppRole::normalize($role->permissions ?? []) as $key)
                                            {{ $catalogue[$key][1] }}{{ $loop->last ? '' : ' · ' }}
                                        @empty
                                            Only "My stats"
                                        @endforelse
                                    </small>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>
                @php($ownBusiness = (int) ($user->business_id ?: session('user.business_id')))
                @php($savedExtra = is_array($user->app_business_ids) ? $user->app_business_ids : (json_decode((string) $user->app_business_ids, true) ?: []))
                @php($ticked = array_map('intval', old('app_business_ids', $savedExtra)))
                <div class="col-md-12 form-group">
                    <label>Businesses in the app <small class="text-muted">(what they see and where they can sell: car service records, POS branches, figures)</small></label>
                    @if($user->exists && $user->hasRole('Admin#'.$user->business_id))
                        <p class="text-muted" style="margin:0 0 6px">This is a portal admin: they see every business and choose which one in the app.</p>
                    @endif
                    <div>
                        @foreach($businesses as $business)
                            @php($own = (int) $business->id === $ownBusiness)
                            <label style="font-weight: normal; margin-right: 18px;">
                                @if($own)
                                    <input type="checkbox" checked disabled> <strong>{{ $business->name }}</strong> <small class="text-muted">(their business)</small>
                                @else
                                    <input type="checkbox" name="app_business_ids[]" value="{{ $business->id }}" {{ in_array((int) $business->id, $ticked, true) ? 'checked' : '' }}>
                                    {{ $business->name }}
                                @endif
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="col-md-6 form-group">
                    <label>Max discount % in POS <small class="text-muted">(with the role permission "Give discounts in POS"; empty = no limit)</small></label>
                    @if($user->exists && $user->hasRole('Admin#'.$user->business_id))
                        <p class="text-muted" style="margin:0 0 6px">This is a portal admin: no discount limit in the app.</p>
                    @endif
                    <div class="input-group">
                        <input type="number" name="max_sales_discount_percent" class="form-control" min="0" max="100" step="0.01" placeholder="No limit"
                               value="{{ old('max_sales_discount_percent', $user->max_sales_discount_percent !== null ? 0 + $user->max_sales_discount_percent : '') }}">
                        <span class="input-group-addon">%</span>
                    </div>
                    <small class="text-muted">The same limit as on the portal user's "Max sales discount percent". Product discounts from Settings → Discounts apply for everyone.</small>
                </div>
                <div class="col-md-6 form-group">
                    <label>Status</label>
                    <select name="status" class="form-control">
                        <option value="active" {{ old('status', $user->status ?? 'active') === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="inactive" {{ old('status', $user->status) === 'inactive' ? 'selected' : '' }}>Inactive (cannot sign in)</option>
                    </select>
                </div>
                <div class="col-md-6 form-group">
                    <label>Password {{ $isEdit ? '' : '*' }} <small class="text-muted">{{ $isEdit ? '(leave empty to keep the current password)' : '(at least 8 characters)' }}</small></label>
                    <input type="password" name="password" class="form-control" autocomplete="new-password" {{ $isEdit ? '' : 'required' }}>
                </div>
                <div class="col-md-6 form-group">
                    <label>Confirm password</label>
                    <input type="password" name="password_confirmation" class="form-control" autocomplete="new-password">
                </div>
            </div>
        @endcomponent

        <div class="text-right">
            <a href="{{ route('mobile-admins.index') }}" class="btn btn-default">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Save</button>
        </div>
    </form>
</section>
@stop
