<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\DefaultAdminService;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class SettingController extends Controller
{
    /**
     * Display the settings dashboard.
     */
    public function index(): View
    {
        $user = auth()->user();
        $settings = SettingService::all();
        $cancellationPolicy = SettingService::getReservationCancellationPolicy();
        $surigaoAreas = SettingService::getSurigaoDeliveryAreas();

        return view('admin.settings.index', compact('user', 'settings', 'cancellationPolicy', 'surigaoAreas'));
    }

    /**
     * Dedicated Surigao City Delivery Location Management page (Barangays & Streets/Puroks).
     */
    public function locations(): View
    {
        abort_if(auth()->user()?->role !== 'admin', 403);
        $surigaoAreas = SettingService::getSurigaoDeliveryAreas();

        return view('admin.locations.index', compact('surigaoAreas'));
    }

    /**
     * Update the authenticated admin's profile information.
     */
    public function updateProfile(Request $request): RedirectResponse
    {
        $user = auth()->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'regex:/^09\d{9}$/'],
        ], [
            'phone.regex' => 'Invalid number',
        ]);

        $user->update($validated);

        return back()->with('success', 'Admin profile updated successfully.');
    }

    /**
     * Display the mandatory first-login password change form for newly provisioned default admins.
     */
    public function forcePasswordChangeForm(): View|RedirectResponse
    {
        $user = auth()->user();
        if (!DefaultAdminService::mustChangePassword($user)) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.force-password-change');
    }

    /**
     * Save the new administrator password on first login and unlock full admin access.
     */
    public function updateForcedPassword(Request $request): RedirectResponse
    {
        $user = auth()->user();

        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        if (Hash::check((string) $request->password, (string) $user->password)) {
            return back()->withErrors([
                'password' => 'Your new password must be different from the current default password.',
            ]);
        }

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        DefaultAdminService::clearMustChangePassword($user);
        $request->session()->regenerate();

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'ADMIN_DEFAULT_PASSWORD_CHANGED',
            'details' => "Default administrator {$user->email} changed the initial default password.",
            'ip_address' => $request->ip(),
        ]);

        return redirect()->route('admin.dashboard')
            ->with('success', 'Default password updated successfully. Welcome to the DairyBox Admin Dashboard.');
    }

    /**
     * Update the admin's password.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = auth()->user();
        $user->update([
            'password' => Hash::make($request->password),
        ]);
        DefaultAdminService::clearMustChangePassword($user);

        return back()->with('success', 'Password updated successfully.');
    }

    /**
     * Update store and operational threshold preferences.
     */
    public function updateStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'store_name' => ['required', 'string', 'max:100'],
            'store_email' => ['required', 'email', 'max:100'],
            'store_phone' => ['nullable', 'string', 'max:50'],
            'store_address' => ['nullable', 'string', 'max:255'],
            'operating_hours' => ['nullable', 'string', 'max:100'],
            'low_stock_threshold' => ['required', 'integer', 'min:1', 'max:1000'],
            'near_expiry_days' => ['required', 'integer', 'min:1', 'max:90'],
            'order_auto_cancel_hours' => ['required', 'integer', 'min:1', 'max:168'],
            'gcash_account_name' => ['nullable', 'string', 'max:100'],
            'gcash_account_number' => ['nullable', 'string', 'max:30'],
            'gcash_qr_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        unset($validated['gcash_qr_image']);

        if ($request->hasFile('gcash_qr_image')) {
            $oldPath = SettingService::get('gcash_qr_path');
            if ($oldPath && \Illuminate\Support\Facades\Storage::disk('public')->exists($oldPath)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($oldPath);
            }
            $validated['gcash_qr_path'] = $request->file('gcash_qr_image')->store('gcash-qr', 'public');
        }

        SettingService::set($validated);

        return back()->with('success', 'Store and operational settings saved successfully.');
    }

    /**
     * Update database-persisted Reservation Cancellation Policy settings.
     */
    public function updateReservationPolicy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cancellation_fee_enabled' => ['nullable', 'boolean'],
            'cancellation_fee_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'cancellation_policy_description' => ['nullable', 'string', 'max:1000'],
        ], [
            'cancellation_fee_percentage.required' => 'Please enter a cancellation fee percentage between 0 and 100.',
            'cancellation_fee_percentage.min' => 'Cancellation fee percentage cannot be less than 0%.',
            'cancellation_fee_percentage.max' => 'Cancellation fee percentage cannot exceed 100%.',
        ]);

        $enabled = $request->boolean('cancellation_fee_enabled');
        $feePercentage = (float) $validated['cancellation_fee_percentage'];
        $description = $validated['cancellation_policy_description'] ?? '';

        SettingService::updateReservationCancellationPolicy(
            $enabled,
            $feePercentage,
            $description,
            auth()->id(),
            $request->ip()
        );

        return back()->with('success', 'Reservation cancellation policy saved successfully.');
    }

    /**
     * Upload, edit, or replace the owner's active GCash QR code from the Admin Dashboard.
     */
    public function upsertGcashQr(Request $request): RedirectResponse
    {
        abort_if(auth()->user()?->role !== 'admin', 403);

        $existingPath = SettingService::get('gcash_qr_path');
        $hasExisting = !empty($existingPath) && Storage::disk('public')->exists($existingPath);

        $validated = $request->validate([
            'gcash_qr_image' => [
                $hasExisting ? 'nullable' : 'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'gcash_account_name' => ['nullable', 'string', 'max:100'],
            'gcash_account_number' => ['nullable', 'string', 'max:30'],
        ], [
            'gcash_qr_image.required' => 'Please upload a clear GCash QR code image.',
            'gcash_qr_image.image' => 'The GCash QR code must be a valid image file (JPG, PNG, or WEBP).',
            'gcash_qr_image.max' => 'The GCash QR image must not exceed 5MB.',
        ]);

        $payload = [
            'gcash_account_name' => filled($validated['gcash_account_name'] ?? null)
                ? trim($validated['gcash_account_name'])
                : null,
            'gcash_account_number' => filled($validated['gcash_account_number'] ?? null)
                ? trim($validated['gcash_account_number'])
                : null,
        ];

        $actionMessage = 'GCash QR payment details updated successfully.';

        if ($request->hasFile('gcash_qr_image')) {
            if (!empty($existingPath) && Storage::disk('public')->exists($existingPath)) {
                Storage::disk('public')->delete($existingPath);
            }
            $payload['gcash_qr_path'] = $request->file('gcash_qr_image')->store('gcash-qr', 'public');
            $actionMessage = $hasExisting
                ? 'GCash QR code replaced successfully.'
                : 'GCash QR code uploaded and activated for checkout.';
        }

        SettingService::set($payload);

        return back()->with('success', $actionMessage);
    }

    /**
     * Delete the active owner GCash QR code.
     */
    public function deleteGcashQr(): RedirectResponse
    {
        abort_if(auth()->user()?->role !== 'admin', 403);

        $existingPath = SettingService::get('gcash_qr_path');
        if (!empty($existingPath) && Storage::disk('public')->exists($existingPath)) {
            Storage::disk('public')->delete($existingPath);
        }

        SettingService::set([
            'gcash_qr_path' => null,
        ]);

        return back()->with('success', 'GCash QR code deleted. Online checkout no longer displays an active QR code.');
    }

    /**
     * Add or update a Surigao City barangay and its corresponding streets/puroks.
     */
    public function upsertSurigaoArea(Request $request): RedirectResponse
    {
        abort_if(auth()->user()?->role !== 'admin', 403);

        $validated = $request->validate([
            'original_barangay' => ['nullable', 'string', 'max:100'],
            'barangay' => ['required', 'string', 'max:100'],
            'streets' => ['required', 'string', 'max:2000'],
        ], [
            'barangay.required' => 'Please enter a Surigao City barangay name.',
            'streets.required' => 'Please enter at least one street or purok.',
        ]);

        $barangayName = trim($validated['barangay']);
        $originalName = trim((string) ($validated['original_barangay'] ?? ''));

        $streets = preg_split('/[\r\n,]+/', $validated['streets']) ?: [];
        $cleanStreets = array_values(array_unique(array_filter(array_map('trim', $streets), fn ($s) => $s !== '')));

        if (empty($cleanStreets)) {
            return back()->withErrors(['streets' => 'Please provide at least one valid street or purok.'])->withInput();
        }

        $areas = SettingService::getSurigaoDeliveryAreas();
        if ($originalName !== '' && $originalName !== $barangayName) {
            unset($areas[$originalName]);
        }
        $areas[$barangayName] = $cleanStreets;

        SettingService::saveSurigaoDeliveryAreas($areas);

        return back()->with('success', "Saved Surigao City delivery area: Brgy. {$barangayName} (" . count($cleanStreets) . " street/purok option(s)).");
    }

    /**
     * Remove a Surigao City barangay from delivery areas.
     */
    public function deleteSurigaoArea(Request $request): RedirectResponse
    {
        abort_if(auth()->user()?->role !== 'admin', 403);

        $barangay = trim((string) $request->input('barangay', ''));
        $areas = SettingService::getSurigaoDeliveryAreas();
        unset($areas[$barangay]);

        SettingService::saveSurigaoDeliveryAreas($areas);

        return back()->with('success', "Removed Brgy. {$barangay} from Surigao City delivery areas.");
    }
}
