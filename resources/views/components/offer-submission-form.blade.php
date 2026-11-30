@props(['submission' => null, 'plots'])
<form method="post" action="{{ route('partner.offers.submit') }}" enctype="multipart/form-data" class="form-stack">
    @csrf
    @if($submission)<input type="hidden" name="submission_id" value="{{ $submission->id }}">@endif
    <label>Petak lahan terverifikasi
        <select name="plot_id" required>
            <option value="">Pilih lahan milik kelompok Anda</option>
            @foreach($plots as $plot)
                <option value="{{ $plot->id }}" @selected((string) old('plot_id', $submission?->plot_id) === (string) $plot->id)>
                    {{ $plot->name }} · {{ $plot->location }} · kapasitas {{ number_format($plot->capacity, 0, ',', '.') }} pohon
                </option>
            @endforeach
        </select>
    </label>
    <label>Jenis bibit<input name="species" value="{{ old('species', $submission?->species) }}" maxlength="120" required></label>
    <label>Deskripsi penawaran<textarea name="description" rows="3" maxlength="3000" required>{{ old('description', $submission?->description) }}</textarea></label>
    <label>Harga adopsi (Rp / pohon)<input type="text" inputmode="numeric" data-rupiah name="price" value="{{ old('price', $submission?->price) }}" required data-money-min="1000" data-money-max="100000000"></label>
    <label>Foto bibit / lahan<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" @required(!$submission)><small>JPG, PNG, WebP · maksimal 5 MB. @if($submission)Kosongkan untuk memakai foto sebelumnya.@endif</small></label>
    <p class="muted">Kuota mengikuti petak lahan yang dipilih. Penawaran terbit setelah disetujui Admin.</p>
    <button class="button">{{ $submission ? 'Kirim Ulang Pengajuan Bibit' : 'Kirim Pengajuan Bibit' }}</button>
</form>
