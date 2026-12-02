<?php

declare(strict_types=1);

use App\Models\User;
use Hwkdo\IntranetAppTickets\Database\Seeders\TicketCategorySeeder;
use Hwkdo\IntranetAppTickets\Enums\TicketRequestStatus;
use Hwkdo\IntranetAppTickets\Models\TicketCategory;
use Hwkdo\IntranetAppTickets\Models\TicketRequest;
use Hwkdo\IntranetAppTickets\Models\TicketRequestAttachment;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->seed(TicketCategorySeeder::class);
    Permission::findOrCreate('see-app-tickets', 'web');
    Storage::fake('local');
});

test('approver can open an image attachment from a pending request', function () {
    [$request, $attachment, $approver] = pendingRequestWithAttachment('image/png', 'foto.png', 'png-bytes');

    $this->actingAs($approver)
        ->get(route('apps.tickets.approvals.show', $request))
        ->assertOk()
        ->assertSee('foto.png')
        ->assertSee(route('apps.tickets.requests.attachments.download', [$request, $attachment]), false);

    $response = $this->actingAs($approver)
        ->get(route('apps.tickets.requests.attachments.download', [$request, $attachment]));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toStartWith('image/png')
        ->and($response->headers->get('content-disposition'))->toContain('inline')
        ->and($response->streamedContent())->toBe('png-bytes');
});

test('approver can download a non-image attachment', function () {
    [$request, $attachment, $approver] = pendingRequestWithAttachment('application/zip', 'unterlagen.zip', 'zip-bytes');

    $response = $this->actingAs($approver)
        ->get(route('apps.tickets.requests.attachments.download', [$request, $attachment]));

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('attachment')
        ->and($response->streamedContent())->toBe('zip-bytes');
});

test('requester can download the attachment and a stranger cannot', function () {
    [$request, $attachment, $approver, $requester] = pendingRequestWithAttachment('application/pdf', 'plan.pdf', 'pdf-bytes');

    $this->actingAs($requester)
        ->get(route('apps.tickets.requests.attachments.download', [$request, $attachment]))
        ->assertOk();

    $stranger = User::factory()->create(['active' => true]);
    $stranger->givePermissionTo('see-app-tickets');

    $this->actingAs($stranger)
        ->get(route('apps.tickets.requests.attachments.download', [$request, $attachment]))
        ->assertForbidden();

    $other = TicketRequest::query()->create([
        'ticket_category_id' => $request->ticket_category_id,
        'requested_by_user_id' => $requester->id,
        'subject' => 'Andere Anfrage',
        'body' => 'Andere',
        'form_data' => [],
        'status' => TicketRequestStatus::Pending,
    ]);

    $this->actingAs($approver)
        ->get(route('apps.tickets.requests.attachments.download', [$other, $attachment]))
        ->assertNotFound();
});

test('approver can still open the attachment when dispatch can be retried', function () {
    [$request, $attachment, $approver] = pendingRequestWithAttachment('application/pdf', 'plan.pdf', 'pdf-bytes');

    $request->update([
        'status' => TicketRequestStatus::Approved,
        'approved_by_user_id' => $approver->id,
        'approved_at' => now(),
        'dispatch_error' => 'Zammad nicht erreichbar',
    ]);

    $this->actingAs($approver)
        ->get(route('apps.tickets.requests.attachments.download', [$request, $attachment]))
        ->assertOk();
});

/**
 * @return array{0: TicketRequest, 1: TicketRequestAttachment, 2: User, 3: User}
 */
function pendingRequestWithAttachment(string $mimeType, string $filename, string $contents): array
{
    $requester = User::factory()->create(['active' => true]);
    $requester->givePermissionTo('see-app-tickets');

    $approver = User::factory()->create(['active' => true]);
    $approver->givePermissionTo('see-app-tickets');
    $role = Role::create(['name' => 'Ticket-Anhang-Genehmiger-'.uniqid(), 'guard_name' => 'web']);
    $approver->assignRole($role);

    $category = TicketCategory::query()->where('slug', 'webchange')->firstOrFail();
    $category->approverRoles()->sync([$role->id]);

    $request = TicketRequest::query()->create([
        'ticket_category_id' => $category->id,
        'requested_by_user_id' => $requester->id,
        'subject' => 'Webchange mit Anhang',
        'body' => 'Bitte prüfen',
        'form_data' => [],
        'status' => TicketRequestStatus::Pending,
    ]);

    $path = 'ticket-requests/'.$request->id.'/'.$filename;
    Storage::disk('local')->put($path, $contents);

    $attachment = TicketRequestAttachment::query()->create([
        'ticket_request_id' => $request->id,
        'disk' => 'local',
        'path' => $path,
        'original_name' => $filename,
        'mime_type' => $mimeType,
        'size' => strlen($contents),
    ]);

    return [$request, $attachment, $approver, $requester];
}
