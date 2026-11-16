<?php

namespace Database\Seeders;

use App\Models\ActivityNotification;
use App\Models\Adoption;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Disbursement;
use App\Models\Member;
use App\Models\Monitoring;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Planting;
use App\Models\Plot;
use App\Models\TerminRule;
use App\Models\Tree;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class CompleteDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('CompleteDemoSeeder hanya untuk local/testing.');
        }

        Storage::disk('local')->put('demo/complete/legal.txt', 'DOKUMEN SIMULASI TREEFUND. Bukan legalitas atau bukti transfer asli.');
        $photoNumbers = ['tanam' => 0, 'monitor' => 0];

        DB::transaction(function () use (&$photoNumbers): void {
            $this->call(TerminRuleSeeder::class);
            $admin = $this->account('admin', 'Rian Pratama', 'admin', true);
            $this->account('verifikator', 'Dewi Lestari', 'admin');
            $donors = collect(['Budi Santoso', 'Siti Rahmawati', 'Andi Wijaya', 'Nadia Putri', 'Komunitas Hijau', 'PT Bumi Lestari'])->map(fn (string $name, int $index): User => $this->account($index === 0 ? 'donatur' : 'donatur'.($index + 1), $name, 'donor'));
            $partners = collect();
            foreach (['approved', 'approved', 'approved', 'pending', 'revision', 'rejected'] as $index => $status) {
                $user = $this->account($index === 0 ? 'mitra' : 'mitra'.($index + 1), ['Joko Susilo', 'Agus Wibowo', 'Wayan Arga', 'Sri Wahyuni', 'Dedi Kurnia', 'Hendra Saputra'][$index], 'partner');
                $partner = Partner::firstOrCreate(['user_id' => $user->id], ['group_name' => ['KTH Ijen Makmur', 'KTH Lereng Lestari', 'KTH Citarum Hijau', 'KTH Wonosari', 'KTH Tunas Harapan', 'KTH Bumi Asri'][$index], 'address' => 'Alamat kelompok simulasi Indonesia', 'bank_name' => 'Bank Simulasi', 'bank_account' => '000000000'.($index + 1), 'account_holder' => $user->name.' (Simulasi)', 'document' => 'demo/complete/legal.txt', 'status' => $status, 'reviewed_by' => $status === 'pending' ? null : $admin->id, 'review_note' => in_array($status, ['revision', 'rejected']) ? 'Simulasi: dokumen legalitas perlu diperbaiki.' : null]);
                $partners->push($partner);
                foreach (['Ketua', 'Sekretaris', 'Bendahara', 'Koordinator Lapangan'] as $member => $position) {
                    Member::firstOrCreate(['partner_id' => $partner->id, 'name' => $member === 0 ? $user->name : 'Anggota Demo '.($index + 1).'-'.$member], ['position' => $position, 'phone' => null]);
                }
            }

            $offers = collect();
            $javaPhotos = ['coffee', 'avocado', 'demo-lahan-01', 'demo-lahan-03', 'demo-lahan-04', 'demo-lahan-06', 'demo-lahan-07', 'demo-lahan-08', 'demo-sengon', 'demo-nangka', 'demo-petai', 'demo-lahan-09'];
            $locations = [['Ijen', 'Banyuwangi, Jawa Timur', -8.128492, 114.28391], ['Lereng Arjuno', 'Malang, Jawa Timur', -7.9142, 112.6282], ['Citarum', 'Bandung, Jawa Barat', -6.979, 107.61]];
            foreach (['Kopi Robusta', 'Alpukat', 'Aren', 'Kemiri', 'Durian', 'Mangga', 'Jati', 'Mahoni', 'Sengon', 'Nangka', 'Petai', 'Jengkol'] as $index => $species) {
                [$region, $location, $lat, $lng] = $locations[$index % 3];
                $plot = Plot::firstOrCreate(['name' => 'Demo Lengkap — '.$region.' '.($index + 1)], ['partner_id' => $partners[$index % 3]->id, 'location' => $location, 'latitude' => $lat + intdiv($index, 3) * 0.002, 'longitude' => $lng, 'capacity' => 100 + $index * 10, 'proposed_species' => $species, 'status' => 'approved', 'reviewed_by' => $admin->id]);
                $offers->push(Offer::firstOrCreate(['plot_id' => $plot->id, 'species' => $species], ['description' => 'Program adopsi '.$species.' bersama kelompok tani '.$region.'. Mencakup bibit, penanaman, perawatan, dan laporan berkala. Data simulasi untuk demonstrasi.', 'price' => 65000 + $index * 10000, 'photo' => 'assets/photos/'.$javaPhotos[$index].'.jpg', 'active' => $index !== 11]));
            }
            foreach (['pending', 'revision', 'rejected'] as $index => $status) {
                Plot::firstOrCreate(['name' => 'Demo Lengkap — Pengajuan '.$status], ['partner_id' => $partners[0]->id, 'location' => 'Banyuwangi, Jawa Timur', 'latitude' => -8.14, 'longitude' => 114.29, 'capacity' => 80, 'proposed_species' => 'Alpukat', 'status' => $status, 'reviewed_by' => $status === 'pending' ? null : $admin->id, 'review_note' => $status === 'pending' ? null : 'Simulasi: perbaiki batas lahan dan dokumen pendukung.']);
            }

            $regionalOffers = $this->seedRegionalPlots($admin);
            $regionalOrders = [18 => 0, 19 => 5, 20 => 9, 21 => 13, 28 => 17, 29 => 20];

            for ($index = 0; $index < 36; $index++) {
                $reference = 'TF-DEMO-LENGKAP-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT);
                if (Adoption::where('reference', $reference)->exists()) {
                    continue;
                }
                $offer = isset($regionalOrders[$index]) ? $regionalOffers[$regionalOrders[$index]] : $offers[$index % 11];
                $donor = $donors[$index % $donors->count()];
                $quantity = in_array($index, [19, 21, 29, 35], true) ? 1 : 2 + $index % 4;
                $status = ['paid', 'paid', 'paid', 'paid', 'pending', 'expired', 'failed', 'review', 'paid'][$index % 9];
                $date = now()->subDays(260 - $index * 3);
                $order = Adoption::create(['user_id' => $donor->id, 'reference' => $reference, 'certificate_name' => $donor->name, 'total' => $offer->price * $quantity, 'status' => $status, 'is_demo' => true, 'expires_at' => $status === 'pending' ? now()->addHour() : $date->copy()->addHour(), 'paid_at' => $status === 'paid' ? $date : null, 'provider_status' => match ($status) {
                    'paid' => 'settlement', 'failed' => 'deny', 'expired' => 'expire', 'review' => 'settlement', default => 'pending'
                }, 'transaction_id' => 'DEMO-ONLY-'.$reference, 'created_at' => $date, 'updated_at' => $date]);
                $item = $order->items()->create(['offer_id' => $offer->id, 'quantity' => $quantity, 'unit_price' => $offer->price]);
                if ($status === 'pending') {
                    $offer->plot->increment('reserved', $quantity);
                }
                if ($status === 'paid') {
                    $offer->plot->increment('confirmed', $quantity);
                    Certificate::create(['adoption_id' => $order->id, 'number' => 'CERT-'.$reference, 'created_at' => $date]);
                    $work = WorkOrder::create(['adoption_item_id' => $item->id, 'partner_id' => $offer->plot->partner_id, 'allocated_amount' => intdiv($order->total * 80, 100), 'status' => 'waiting', 'created_at' => $date]);
                    $evidenceStatus = match (true) {
                        in_array($index, [8, 10], true) => 'pending',
                        in_array($index, [9, 11], true) => 'revision',
                        isset($regionalOrders[$index]), in_array($index, [26, 30, 35], true) => 'approved',
                        default => null,
                    };
                    for ($number = 1; $number <= $quantity; $number++) {
                        $tree = Tree::create(['adoption_item_id' => $item->id, 'code' => $reference.'-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT)]);
                        if ($evidenceStatus === null || $number !== 1) {
                            continue;
                        }

                        $approved = $evidenceStatus === 'approved';
                        Planting::create([
                            'tree_id' => $tree->id, 'planted_at' => $date->copy()->addDays(3),
                            'latitude' => (float) $offer->plot->latitude + ($index + 1) * 0.00003,
                            'longitude' => (float) $offer->plot->longitude + 0.00004,
                            'photo' => $this->evidencePhoto('tanam', ++$photoNumbers['tanam']),
                            'status' => $evidenceStatus, 'reviewed_by' => $approved ? $admin->id : null,
                            'review_note' => $evidenceStatus === 'revision' ? 'Simulasi: foto perlu menampilkan label pohon.' : null,
                        ]);
                        if ($approved) {
                            foreach ([35, 70] as $round => $days) {
                                $reportStatus = $round === 0 ? 'approved' : ['approved', 'pending', 'revision'][$index % 3];
                                $health = $index % 4 === 0 && $round === 1 ? 'care' : 'healthy';
                                $careNote = $health === 'care'
                                    ? 'Simulasi: kelembapan tanah menurun. Mitra menambah mulsa dan mencatat jadwal penyiraman.'
                                    : 'Simulasi: tunas berkembang dan daun tampak sehat. Mitra melanjutkan pemeliharaan.';
                                Monitoring::create([
                                    'tree_id' => $tree->id, 'observed_at' => $date->copy()->addDays($days),
                                    'height' => 48 + $index % 12 * 3 + $round * 15,
                                    'health' => $health, 'care_note' => $careNote,
                                    'photo' => $this->evidencePhoto('monitor', ++$photoNumbers['monitor']),
                                    'status' => $reportStatus, 'reviewed_by' => $reportStatus === 'approved' ? $admin->id : null,
                                    'review_note' => $reportStatus === 'revision' ? 'Simulasi: lengkapi detail tindakan perawatan.' : null,
                                ]);
                            }
                        }
                    }
                    $milestones = ['paid'];
                    if ($evidenceStatus === 'approved' && $quantity === 1) {
                        $work->update(['status' => 'planted']);
                        $milestones = ['paid', 'planted', 'monitored'];
                    }
                    foreach (TerminRule::whereIn('milestone', $milestones)->get() as $rule) {
                        $fundStatus = ['pending', 'approved', 'paid', 'revision'][$index % 4];
                        Disbursement::create(['work_order_id' => $work->id, 'termin_rule_id' => $rule->id, 'amount' => intdiv($work->allocated_amount * $rule->percentage, 100), 'status' => $fundStatus, 'note' => 'SIMULASI pencairan, bukan transfer bank asli.', 'approved_by' => in_array($fundStatus, ['approved', 'paid']) ? $admin->id : null, 'recorded_by' => $fundStatus === 'paid' ? $admin->id : null, 'transferred_at' => $fundStatus === 'paid' ? today()->subDays(3) : null, 'proof' => $fundStatus === 'paid' ? 'demo/complete/legal.txt' : null]);
                    }
                }
                ActivityNotification::create(['user_id' => $donor->id, 'title' => '[Demo] Pembaruan adopsi '.$reference, 'body' => 'Status simulasi: '.$status.'. Buka rincian adopsi untuk melihat perkembangan.', 'url' => '/orders/'.$order->id, 'read_at' => $index % 2 === 0 ? now() : null, 'created_at' => $date]);
                AuditLog::create(['actor_id' => $admin->id, 'action' => 'demo.seeded', 'subject_type' => Adoption::class, 'subject_id' => $order->id, 'details' => ['simulation' => true, 'status' => $status], 'created_at' => $date]);
            }
            foreach ($partners as $partner) {
                ActivityNotification::firstOrCreate(['user_id' => $partner->user_id, 'title' => '[Demo] Status kelompok '.$partner->group_name], ['body' => 'Status pengajuan kelompok simulasi: '.$partner->status.'.', 'url' => '/dashboard']);
            }
            ActivityNotification::firstOrCreate(['user_id' => $admin->id, 'title' => '[Demo] Antrean verifikasi siap ditinjau'], ['body' => 'Tinjau pengajuan mitra, lahan, bukti tanam, monitoring, dan pencairan simulasi.', 'url' => '/dashboard']);
        });
    }

    /** @return list<Offer> */
    private function seedRegionalPlots(User $admin): array
    {
        $groups = [
            'sumatra' => ['KTH Naungan Sumatra', 'Nur Hasanah'],
            'kalimantan' => ['KTH Rimba Kalimantan', 'Rudi Darmawan'],
            'sulawesi' => ['KTH Lestari Sulawesi', 'Maria Rante'],
            'nusatenggara' => ['KTH Mata Air Nusa', 'Yohanis Leki'],
            'maluku' => ['KTH Rempah Maluku', 'Salma Latukau'],
            'papua' => ['KTH Tunas Papua', 'Samuel Wenda'],
        ];
        $partners = [];
        foreach ($groups as $key => [$group, $name]) {
            $user = $this->account('mitra-'.$key, $name, 'partner');
            $partners[$key] = Partner::firstOrCreate(['user_id' => $user->id], [
                'group_name' => $group, 'address' => 'Kelompok tani simulasi, tidak mewakili kelompok nyata.',
                'bank_name' => 'Bank Simulasi', 'bank_account' => '0000000000',
                'account_holder' => $name.' (Simulasi)', 'document' => 'demo/complete/legal.txt',
                'status' => 'approved', 'reviewed_by' => $admin->id,
            ]);
        }

        $locations = [
            ['sumatra', 'Dataran Gayo', 'Aceh Tengah, Aceh', 4.625, 96.85, 'Kopi Arabika', 'demo-lahan-24'],
            ['sumatra', 'Perbukitan Karo', 'Karo, Sumatera Utara', 3.105, 98.405, 'Alpukat', 'demo-lahan-28'],
            ['sumatra', 'Dataran Kerinci', 'Kerinci, Jambi', -2.14, 101.47, 'Kopi Arabika', 'demo-lahan-25'],
            ['sumatra', 'Pesisir Bukit Barisan', 'Tanggamus, Lampung', -5.475, 104.675, 'Kakao', 'demo-kakao-buah'],
            ['sumatra', 'Lembah Harau', 'Lima Puluh Kota, Sumatera Barat', -0.105, 100.675, 'Durian', 'demo-lahan-10'],
            ['kalimantan', 'Tembawang Sanggau', 'Sanggau, Kalimantan Barat', 0.209, 110.513, 'Durian', 'demo-wanatani'],
            ['kalimantan', 'Rimba Kutai', 'Kutai Kartanegara, Kalimantan Timur', -0.365, 116.86, 'Ulin', 'demo-lahan-11'],
            ['kalimantan', 'Hulu Kahayan', 'Gunung Mas, Kalimantan Tengah', -1.115, 113.875, 'Jelutung', 'demo-lahan-12'],
            ['kalimantan', 'Perbukitan Meratus', 'Hulu Sungai Tengah, Kalimantan Selatan', -2.7, 115.51, 'Kemiri', 'demo-lahan-13'],
            ['sulawesi', 'Kebun Luwu Utara', 'Luwu Utara, Sulawesi Selatan', -2.55, 120.34, 'Kakao', 'demo-lahan-26'],
            ['sulawesi', 'Lereng Toraja', 'Toraja Utara, Sulawesi Selatan', -2.96, 119.87, 'Kopi Arabika', 'demo-lahan-22'],
            ['sulawesi', 'Kebun Kakao Poso', 'Poso, Sulawesi Tengah', -1.58, 120.64, 'Kakao', 'demo-lahan-27'],
            ['sulawesi', 'Kaki Gunung Klabat', 'Minahasa Utara, Sulawesi Utara', 1.43, 125.02, 'Kakao', 'demo-kakao-pohon'],
            ['nusatenggara', 'Hulu Kintamani', 'Bangli, Bali', -8.255, 115.315, 'Kopi Arabika', 'demo-lahan-23'],
            ['nusatenggara', 'Lereng Rinjani', 'Lombok Utara, Nusa Tenggara Barat', -8.35, 116.41, 'Alpukat', 'demo-lahan-14'],
            ['nusatenggara', 'Dataran Bajawa', 'Ngada, Nusa Tenggara Timur', -8.82, 120.98, 'Kopi Arabika', 'demo-lahan-21'],
            ['nusatenggara', 'Hulu Mutis', 'Timor Tengah Selatan, Nusa Tenggara Timur', -9.59, 124.23, 'Cendana', 'demo-lahan-15'],
            ['maluku', 'Kebun Pala Banda', 'Maluku Tengah, Maluku', -4.524, 129.904, 'Pala', 'demo-lahan-16'],
            ['maluku', 'Kebun Rempah Ambon', 'Ambon, Maluku', -3.655, 128.205, 'Cengkih', 'demo-lahan-17'],
            ['maluku', 'Kebun Halmahera', 'Halmahera Barat, Maluku Utara', 1.1, 127.52, 'Pala', 'demo-lahan-18'],
            ['papua', 'Kebun Sentani', 'Jayapura, Papua', -2.585, 140.49, 'Kakao', 'demo-lahan-29'],
            ['papua', 'Lembah Baliem', 'Jayawijaya, Papua Pegunungan', -4.06, 138.89, 'Kopi Arabika', 'demo-lahan-20'],
            ['papua', 'Kebun Pegunungan Arfak', 'Pegunungan Arfak, Papua Barat', -1.11, 133.9, 'Buah Merah', 'demo-lahan-19'],
            ['papua', 'Hulu Klamono', 'Sorong, Papua Barat Daya', -1.06, 131.59, 'Matoa', 'demo-lahan-02'],
        ];
        $offers = [];
        foreach ($locations as $index => [$region, $name, $location, $latitude, $longitude, $species, $photo]) {
            $plot = Plot::firstOrCreate(['name' => 'Demo — '.$name], [
                'partner_id' => $partners[$region]->id, 'location' => $location,
                'latitude' => $latitude, 'longitude' => $longitude,
                'capacity' => 40 + ($index % 8) * 25, 'proposed_species' => $species,
                'status' => 'approved', 'reviewed_by' => $admin->id,
            ]);
            $offers[] = Offer::firstOrCreate(['plot_id' => $plot->id, 'species' => $species], [
                'description' => 'Simulasi adopsi '.$species.' di '.$location.'. Paket mencakup bibit, penanaman, dan laporan pemeliharaan. Titik menunjukkan area perkiraan dan foto merupakan referensi.',
                'price' => 75000 + ($index % 7) * 15000,
                'photo' => 'assets/photos/'.$photo.'.jpg', 'active' => true,
            ]);
        }

        return $offers;
    }

    private function evidencePhoto(string $kind, int $number): string
    {
        $filename = sprintf('demo-%s-%02d.jpg', $kind, $number);
        $destination = 'demo/complete/'.$filename;
        Storage::disk('local')->put($destination, file_get_contents(public_path('assets/photos/'.$filename)));

        return $destination;
    }

    private function account(string $alias, string $name, string $role, bool $finance = false): User
    {
        return User::firstOrCreate(['email' => $alias.'@treefund.test'], ['name' => $name, 'password' => Hash::make('TreeFund!2026'), 'role' => $role, 'can_manage_finance' => $finance, 'email_verified_at' => now()]);
    }
}
