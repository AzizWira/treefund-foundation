<?php

namespace Tests\Feature;

use App\Models\Offer;
use App\Models\OfferSubmission;
use App\Models\Partner;
use App\Models\Plot;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OfferSubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        Storage::fake('public');
        $this->seed(DemoSeeder::class);
    }

    private function payload(Plot $plot): array
    {
        return ['plot_id' => $plot->id, 'species' => 'Bibit Uji', 'description' => 'Bibit untuk penanaman kelompok.', 'price' => '10.000', 'photo' => UploadedFile::fake()->image('bibit.jpg')];
    }

    public function test_partner_submission_requires_review_and_can_be_revised_then_published_once(): void
    {
        $partner = Partner::where('status', 'approved')->firstOrFail();
        $plot = Plot::where('partner_id', $partner->id)->where('status', 'approved')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();
        $count = Offer::count();
        $this->actingAs($partner->user)->get('/partner/offers')->assertOk();
        $this->post('/partner/offers', $this->payload($plot))->assertSessionHasNoErrors()->assertRedirect('/partner/offers');
        $submission = OfferSubmission::sole();
        $this->assertSame(10000, $submission->price);
        $this->assertSame('pending', $submission->status);
        $this->assertSame($count, Offer::count());
        $this->post('/partner/offers', $this->payload($plot))->assertSessionHasErrors('species');
        $this->actingAs($admin)->get('/admin/offer-submissions')->assertOk()->assertSee('Bibit Uji');
        $url = '/admin/offer-submissions/'.$submission->id.'/review';
        $this->post($url, ['decision' => 'revision'])->assertSessionHasErrors('review_note');
        $this->post($url, ['decision' => 'revision', 'review_note' => 'Lengkapi deskripsi bibit.'])->assertSessionHasNoErrors();
        $photo = $submission->photo;
        $payload = $this->payload($plot);
        unset($payload['photo']);
        $payload['submission_id'] = $submission->id;
        $payload['price'] = '100.000';
        $this->actingAs($partner->user)->post('/partner/offers', $payload)->assertSessionHasNoErrors();
        $this->assertSame($photo, $submission->fresh()->photo);
        $this->actingAs($admin)->post($url, ['decision' => 'approved'])->assertSessionHasNoErrors();
        $offer = $submission->fresh()->offer;
        $this->assertSame('approved', $submission->fresh()->status);
        $this->assertEquals(100000, $offer->price);
        $this->assertTrue($offer->active);
        $this->assertSame($count + 1, Offer::count());
        $this->post($url, ['decision' => 'approved'])->assertSessionHasErrors('decision');
        $this->assertSame($count + 1, Offer::count());
        $this->get('/catalog?q=Bibit%20Uji')->assertOk()->assertSee('Bibit Uji');
    }

    public function test_partner_cannot_submit_for_other_group_or_review_and_donor_cannot_submit(): void
    {
        $plot = Plot::where('status', 'approved')->firstOrFail();
        $other = $plot->partner->replicate();
        $other->user_id = User::factory()->create(['role' => 'partner', 'email_verified_at' => now()])->id;
        $other->save();
        $this->actingAs($other->user)->post('/partner/offers', $this->payload($plot))->assertNotFound();
        $this->get('/admin/offer-submissions')->assertRedirect('/dashboard');
        $this->actingAs($plot->partner->user)->post('/partner/offers', $this->payload($plot))->assertSessionHasNoErrors();
        $submission = OfferSubmission::sole();
        $this->actingAs($other->user)->post('/admin/offer-submissions/'.$submission->id.'/review', ['decision' => 'approved'])->assertForbidden();
        $this->actingAs(User::where('role', 'donor')->firstOrFail())->post('/partner/offers', $this->payload($plot))->assertForbidden();
        $this->assertSame(1, OfferSubmission::count());
        $this->assertSame('pending', $submission->fresh()->status);
    }

    public function test_unapproved_plot_blocks_publication_and_admin_can_still_create_directly_with_formatted_price(): void
    {
        $plot = Plot::where('status', 'approved')->firstOrFail();
        $this->actingAs($plot->partner->user)->post('/partner/offers', $this->payload($plot))->assertSessionHasNoErrors();
        $submission = OfferSubmission::sole();
        $plot->update(['status' => 'revision']);
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $this->post('/admin/offer-submissions/'.$submission->id.'/review', ['decision' => 'approved'])->assertSessionHasErrors('decision');
        $this->assertSame('pending', $submission->fresh()->status);
        $plot->update(['status' => 'approved']);
        $payload = $this->payload($plot);
        unset($payload['photo']);
        $payload['active'] = '1';
        $this->post('/admin/catalog', $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('offers', ['species' => 'Bibit Uji', 'price' => 10000, 'active' => 1]);
        $payload['price'] = '1.00';
        $this->post('/admin/catalog', $payload)->assertSessionHasErrors('price');
    }
}
