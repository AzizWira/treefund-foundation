<?php

namespace App\Http\Controllers;

use App\Models\Offer;
use App\Models\OfferSubmission;
use App\Models\Partner;
use App\Models\Plot;
use App\Services\ActivityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class OfferSubmissionController extends Controller
{
    public function partnerIndex(Request $request): mixed
    {
        $partner = $request->user()->partner;
        $submissions = OfferSubmission::with('plot', 'partner', 'offer')->where('partner_id', $partner?->id ?? 0)
            ->when($request->filled('q'), fn ($query) => $query->where('species', 'like', '%'.$request->input('q').'%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->latest()->paginate(10)->withQueryString();
        $plots = Plot::where('partner_id', $partner?->id ?? 0)->where('status', 'approved')->orderBy('name')->get();

        return view('partner.offers', compact('partner', 'submissions', 'plots'));
    }

    public function submit(Request $request, ActivityService $activity): mixed
    {
        $partner = $request->user()->partner;
        abort_unless($partner?->status === 'approved', 403, 'Kemitraan harus disetujui terlebih dahulu.');
        $data = $request->validate([
            'submission_id' => 'nullable|integer|min:1', 'plot_id' => 'required|integer',
            'species' => 'required|string|max:120', 'description' => 'required|string|max:3000',
            'price' => 'required|integer|min:1000|max:100000000',
            'photo' => ($request->filled('submission_id') ? 'nullable' : 'required').'|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);
        $photo = null;
        try {
            DB::transaction(function () use ($request, $partner, $data, $activity, &$photo): void {
                $partner = Partner::lockForUpdate()->findOrFail($partner->id);
                abort_unless($partner->status === 'approved', 409, 'Profil Mitra perlu diverifikasi kembali.');
                $submission = $request->filled('submission_id')
                    ? OfferSubmission::where('partner_id', $partner->id)->lockForUpdate()->findOrFail($data['submission_id'])
                    : new OfferSubmission(['partner_id' => $partner->id]);
                if ($submission->exists && $submission->status !== 'revision') {
                    throw ValidationException::withMessages(['submission_id' => 'Hanya pengajuan yang dikembalikan dapat diperbaiki.']);
                }
                Plot::where('partner_id', $partner->id)->where('status', 'approved')->findOrFail($data['plot_id']);
                $species = trim($data['species']);
                $duplicate = OfferSubmission::where('partner_id', $partner->id)->where('plot_id', $data['plot_id'])
                    ->where('species', $species)->where('status', 'pending')
                    ->when($submission->exists, fn ($query) => $query->where('id', '!=', $submission->id))->exists();
                if ($duplicate) {
                    throw ValidationException::withMessages(['species' => 'Pengajuan bibit ini masih menunggu pemeriksaan Admin.']);
                }
                if ($request->hasFile('photo')) {
                    $photo = $request->file('photo')->store('offer-submissions', 'public');
                }
                $submission->fill([
                    'plot_id' => $data['plot_id'], 'species' => $species, 'description' => $data['description'],
                    'price' => $data['price'], 'photo' => $photo ?? $submission->photo, 'status' => 'pending',
                    'review_note' => null, 'reviewed_by' => null, 'reviewed_at' => null,
                ])->save();
                $activity->audit('offer.submitted', $submission);
                $activity->notifyAdmins('Pengajuan bibit baru', $species.' di '.$submission->plot->name,
                    route('admin.offer-submissions', ['q' => $species]));
            });
        } catch (\Throwable $error) {
            if ($photo !== null) {
                Storage::disk('public')->delete($photo);
            }
            throw $error;
        }

        return redirect()->route('partner.offers')->with('success', 'Pengajuan bibit dikirim untuk verifikasi Admin.');
    }

    public function adminIndex(Request $request): mixed
    {
        $submissions = OfferSubmission::with('partner', 'plot', 'offer')
            ->when($request->filled('q'), fn ($query) => $query->where(fn ($query) => $query->where('species', 'like', '%'.$request->input('q').'%')
                ->orWhereHas('plot', fn ($query) => $query->where('name', 'like', '%'.$request->input('q').'%'))))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->latest()->paginate(10)->withQueryString();

        return view('admin.offer-submissions', compact('submissions'));
    }

    public function review(Request $request, OfferSubmission $submission, ActivityService $activity): mixed
    {
        $data = $request->validate([
            'decision' => 'required|in:approved,revision',
            'review_note' => 'required_if:decision,revision|nullable|string|max:2000',
        ]);
        DB::transaction(function () use ($request, $submission, $activity, $data): void {
            $partner = Partner::lockForUpdate()->findOrFail($submission->partner_id);
            $submission = OfferSubmission::lockForUpdate()->findOrFail($submission->id);
            if ($submission->status !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'Pengajuan ini sudah diperiksa. Muat ulang daftar pengajuan.']);
            }
            if ($data['decision'] === 'approved') {
                $plot = Plot::lockForUpdate()->findOrFail($submission->plot_id);
                if ($partner->status !== 'approved' || $plot->status !== 'approved' || $plot->partner_id !== $partner->id) {
                    throw ValidationException::withMessages(['decision' => 'Mitra dan lahan harus terverifikasi sebelum penawaran diterbitkan.']);
                }
                $offer = Offer::create([
                    'plot_id' => $plot->id, 'species' => $submission->species,
                    'description' => $submission->description, 'price' => $submission->price,
                    'photo' => $submission->photo, 'active' => true,
                ]);
                $submission->offer_id = $offer->id;
            }
            $submission->fill([
                'status' => $data['decision'], 'review_note' => $data['review_note'] ?? null,
                'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
            ])->save();
            $activity->audit('offer.'.$data['decision'], $submission, ['note' => $data['review_note'] ?? null]);
            $activity->notify($partner->user_id, 'Hasil verifikasi bibit',
                $submission->species.($submission->status === 'approved'
                    ? ' telah disetujui dan diterbitkan di katalog.'
                    : ' perlu diperbaiki. '.$submission->review_note), route('partner.offers'));
        });

        return back()->with('success', 'Keputusan verifikasi bibit disimpan.');
    }
}
