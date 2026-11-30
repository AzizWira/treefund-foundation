@extends('layouts.app')
@section('title', 'Pengajuan Bibit')
@section('content')
<div class="page-heading"><div><h1>Pengajuan Bibit</h1><p>Ajukan jenis bibit, harga, dan foto untuk lahan kelompok Anda.</p></div></div>
@if($partner?->status !== 'approved')
<section class="panel"><p>Profil kemitraan perlu disetujui sebelum mengajukan bibit.</p><a class="button secondary" href="{{ route('partner.partnership') }}">Buka Profil Kemitraan</a></section>
@elseif($plots->isEmpty())
<section class="panel"><p>Belum ada lahan terverifikasi. Ajukan lahan terlebih dahulu untuk menyiapkan penawaran bibit.</p><a class="button secondary" href="{{ route('partner.plots') }}">Buka Pengajuan Lahan</a></section>
@else
<section class="panel"><details @if($errors->any() && !old('submission_id')) open @endif><summary>+ Ajukan Bibit</summary><x-offer-submission-form :plots="$plots"/></details></section>
@endif
<x-filters :statuses="['pending'=>'Menunggu verifikasi', 'revision'=>'Perlu perbaikan', 'approved'=>'Disetujui']"/>
@forelse($submissions as $submission)
<section class="panel">
<x-offer-submission-detail :submission="$submission"/>
@if($submission->status === 'revision' && $partner?->status === 'approved' && $plots->isNotEmpty())
<details @if((string) old('submission_id') === (string) $submission->id) open @endif><summary>Perbaiki Pengajuan</summary><x-offer-submission-form :submission="$submission" :plots="$plots"/></details>
@endif
</section>
@empty
<section class="panel"><x-empty title="Belum ada pengajuan bibit" text="Pengajuan dan hasil verifikasi Admin akan tampil di sini."/></section>
@endforelse
{{ $submissions->links() }}
@endsection
