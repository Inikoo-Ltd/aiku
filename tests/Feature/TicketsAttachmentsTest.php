<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Sep 2026 10:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use App\Actions\Helpers\Ticket\StoreTicket;
use App\Actions\Helpers\Ticket\StoreTicketComment;
use App\Actions\Retina\Dropshipping\Ticket\StoreRetinaTicket;
use Illuminate\Support\Facades\DB;
use App\Enums\Helpers\Ticket\TicketStatusEnum;
use App\Mcp\Servers\AikuServer;
use App\Models\SysAdmin\User;
use App\Mcp\Tools\TicketAttachmentTool;
use App\Mcp\Tools\TicketsTool;
use App\Mcp\Tools\TicketUploadLinkTool;
use App\Mcp\Tools\TicketWriteTool;
use App\Actions\Helpers\Ticket\UpdateTicket;
use App\Models\Helpers\TicketComment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeAll(function () {
    loadDBWithShop();
});

/* Laravel writes datetimes as naive UTC strings, so a Postgres session on any other zone
   stores them shifted and hands them back shifted: a waiting_at written a second ago reads
   hours old, and a fixture written at 11:48 comes back at another time entirely. Pinned for
   this file only, and put back afterwards so no other suite inherits it. */
beforeEach(function () {
    DB::statement("set time zone 'UTC'");

    list($this->organisation, $this->user, $this->shop) = createShop();
    $this->group    = $this->organisation->group;
    $this->website  = createWebsite($this->shop);
    $this->website->update(['status' => true]);
    $this->customer = createCustomer($this->shop);
    $this->webUser  = createWebUser($this->customer);

    app()->instance('group', $this->group);
    setPermissionsTeamId($this->group->id);
    $this->user->assignRole('help-desk-supervisor');
    $this->user->forgetWildcardPermissionIndex();
    Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);
    actingAs($this->user);
});

afterEach(function () {
    DB::statement('set time zone default');
});

test('screenshots can be attached to tickets and comments', function () {
    $ticket = StoreTicket::make()->action($this->group, [
        'subject' => 'Broken layout, see screenshot',
        'images'  => [UploadedFile::fake()->image('shot.png', 400, 300)],
    ]);
    $comment = StoreTicketComment::make()->action($ticket, $this->user, [
        'images' => [UploadedFile::fake()->image('one.png'), UploadedFile::fake()->image('two.jpg')],
    ]);

    expect($ticket->getMedia('ticket_images'))->toHaveCount(1)
        ->and($comment->body)->toBe('')
        ->and($comment->getMedia('ticket_images'))->toHaveCount(2)
        ->and($ticket->ticketImageSources()[0])->toHaveKey('original');

    post(route('grp.models.ticket.comment.store', $ticket->id), [])->assertSessionHasErrors('body');
});

test('pdf, word, excel, csv and zip files can be attached to tickets and comments', function () {
    $directory = sys_get_temp_dir().'/ticket_files_'.uniqid();
    mkdir($directory);

    $spreadsheet = new PhpOffice\PhpSpreadsheet\Spreadsheet();
    $spreadsheet->getActiveSheet()->setCellValue('A1', 'qty');
    (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save("$directory/stock.xlsx");
    (new PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet))->save("$directory/legacy.xls");

    $docx = new ZipArchive();
    $docx->open("$directory/notes.docx", ZipArchive::CREATE);
    $docx->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
    $docx->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"/>');
    $docx->close();

    $bundle = new ZipArchive();
    $bundle->open("$directory/bundle.zip", ZipArchive::CREATE);
    $bundle->addFromString('logs/error.log', "boom\n");
    $bundle->close();

    $ticket = StoreTicket::make()->action($this->group, [
        'subject' => 'Invoice looks wrong',
        'images'  => [UploadedFile::fake()->createWithContent('invoice.pdf', "%PDF-1.4\n%%EOF\n")],
    ]);
    $comment = StoreTicketComment::make()->action($ticket, $this->user, [
        'images' => [
            new UploadedFile("$directory/stock.xlsx", 'stock.xlsx', null, null, true),
            new UploadedFile("$directory/legacy.xls", 'legacy.xls', null, null, true),
            new UploadedFile("$directory/notes.docx", 'notes.docx', null, null, true),
            UploadedFile::fake()->createWithContent('orders.csv', "reference,qty\nA-1,2\n"),
            UploadedFile::fake()->image('shot.png'),
        ],
    ]);
    $zipComment = StoreTicketComment::make()->action($ticket, $this->user, [
        'images' => [new UploadedFile("$directory/bundle.zip", 'bundle.zip', null, null, true)],
    ]);

    expect($ticket->getMedia('ticket_attachments'))->toHaveCount(1)
        ->and($ticket->ticketAttachments()[0])->toMatchArray(['name' => 'invoice.pdf', 'mime' => 'application/pdf'])
        ->and(collect($comment->ticketAttachments())->pluck('name')->sort()->values()->all())->toBe(['legacy.xls', 'notes.docx', 'orders.csv', 'stock.xlsx'])
        ->and($comment->getMedia('ticket_images'))->toHaveCount(1)
        ->and($zipComment->ticketAttachments()[0]['name'])->toBe('bundle.zip');

    foreach ([UploadedFile::fake()->createWithContent('notes.txt', "plain text\n")] as $rejectedFile) {
        expect(fn () => StoreTicketComment::make()->action($ticket, $this->user, ['images' => [$rejectedFile]]))
            ->toThrow(Illuminate\Validation\ValidationException::class);
    }
});

test('videos up to 50 MB can be attached, other files stay capped at 10 MB, and videos stream with range requests', function () {
    $mp4Header       = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom";
    $movHeader       = "\x00\x00\x00\x14ftypqt  \x00\x00\x00\x00qt  ";
    $webmHeader      = "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x04\x42\x85\x81\x02";
    $elevenMegabytes = 11 * 1024 * 1024;

    $ticket = StoreTicket::make()->action($this->group, [
        'subject' => 'Screen recording of the bug',
        'images'  => [
            UploadedFile::fake()->createWithContent('recording.mp4', str_pad($mp4Header, $elevenMegabytes, "\0")),
            UploadedFile::fake()->createWithContent('iphone.mov', str_pad($movHeader, 2048, "\0")),
            UploadedFile::fake()->createWithContent('capture.webm', str_pad($webmHeader, 2048, "\0")),
        ],
    ]);

    expect(collect($ticket->ticketAttachments())->pluck('name')->sort()->values()->all())->toBe(['capture.webm', 'iphone.mov', 'recording.mp4']);

    expect(fn () => StoreTicketComment::make()->action($ticket, $this->user, [
        'images' => [UploadedFile::fake()->createWithContent('huge.pdf', str_pad("%PDF-1.4\n", $elevenMegabytes, ' ')."\n%%EOF\n")],
    ]))->toThrow(Illuminate\Validation\ValidationException::class);

    $recording = $ticket->getMedia('ticket_attachments')->firstWhere('name', 'recording.mp4');

    get(route('grp.tickets.attachments.show', ['ticket' => $ticket->reference, 'media' => $recording->ulid]), ['Range' => 'bytes=0-99'])
        ->assertStatus(206)
        ->assertHeader('Content-Range', 'bytes 0-99/'.$elevenMegabytes)
        ->assertHeader('Content-Type', 'video/mp4');
});

test('ticket attachments are served inline through the ticket, only to people who can see them', function () {
    $pdf = fn (string $name) => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%%EOF\n");

    $ticket          = StoreTicket::make()->action($this->group, ['subject' => 'Attachment route', 'images' => [$pdf('ticket.pdf')]]);
    $internalComment = StoreTicketComment::make()->action($ticket, $this->user, ['images' => [$pdf('internal.pdf')]]);
    $internalComment->update(['is_internal' => true]);
    $otherTicket = StoreTicket::make()->action($this->group, ['subject' => 'Someone else', 'images' => [$pdf('other.pdf')]]);

    $ticketPdf   = $ticket->getMedia('ticket_attachments')->first();
    $internalPdf = $internalComment->getMedia('ticket_attachments')->first();
    $otherPdf    = $otherTicket->getMedia('ticket_attachments')->first();
    $urlFor      = fn ($media) => route('grp.tickets.attachments.show', ['ticket' => $ticket->reference, 'media' => $media->ulid]);

    expect($ticket->ticketAttachments()[0]['url'])->toBe($urlFor($ticketPdf));

    $response = get($urlFor($ticketPdf))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->get('Content-Disposition'))->toStartWith('inline');
    get($urlFor($internalPdf))->assertOk();
    get($urlFor($otherPdf))->assertNotFound();

    $ticket->update(['is_confidential' => true]);
    actingAs(User::factory()->create(['group_id' => $this->group->id]));
    get($urlFor($ticketPdf))->assertForbidden();
    actingAs($this->user);

    Storage::disk($ticketPdf->disk)->delete($ticketPdf->getPathRelativeToRoot());
    get($urlFor($ticketPdf))->assertNotFound();
});

test('customers get attachments of their ticket through retina, never those of internal comments', function () {
    $pdf = fn (string $name) => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%%EOF\n");

    $ticket          = StoreRetinaTicket::make()->action($this->webUser, ['subject' => 'Invoice attached']);
    $customerComment = StoreTicketComment::make()->action($ticket, $this->webUser, ['images' => [$pdf('invoice.pdf')]]);
    $internalComment = StoreTicketComment::make()->action($ticket, $this->user, ['images' => [$pdf('internal.pdf')]]);
    $internalComment->update(['is_internal' => true]);

    $attachmentUrl = fn ($comment) => 'http://'.$this->website->domain.'/app/dropshipping/support/'.$ticket->reference.'/attachments/'.$comment->getMedia('ticket_attachments')->first()->ulid;

    $this->actingAs($this->webUser, 'retina')->get($attachmentUrl($customerComment))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($this->webUser, 'retina')->get($attachmentUrl($internalComment))->assertNotFound();
});

test('the attachment gallery lists ticket and visible comment files newest first, with thumbnails for images', function () {
    $pdf = fn (string $name) => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%%EOF\n");

    $ticket = StoreTicket::make()->action($this->group, ['subject' => 'Gallery', 'images' => [UploadedFile::fake()->image('screen.png', 200, 100), $pdf('spec.pdf')]]);
    StoreTicketComment::make()->action($ticket, $this->user, ['images' => [$pdf('reply.pdf')]]);
    StoreTicketComment::make()->action($ticket, $this->user, ['images' => [$pdf('internal.pdf')]])->update(['is_internal' => true]);

    $gallery = collect($ticket->attachmentGalleryFor($this->user));
    $specPdf = $ticket->getMedia('ticket_attachments')->first();

    expect($gallery->pluck('name')->all())->toBe(['internal.pdf', 'reply.pdf', 'spec.pdf', 'screen.png'])
        ->and($gallery->firstWhere('name', 'screen.png')['thumbnail'])->toHaveKey('original')
        ->and($gallery->firstWhere('name', 'spec.pdf')['thumbnail'])->toBeNull()
        ->and($gallery->firstWhere('name', 'spec.pdf')['url'])->toBe(route('grp.tickets.attachments.show', ['ticket' => $ticket->reference, 'media' => $specPdf->ulid]));

    setPermissionsTeamId($this->group->id);
    $clerk = User::factory()->create(['group_id' => $this->group->id]);
    $clerk->assignRole('help-desk-clerk');
    expect(collect($ticket->attachmentGalleryFor($clerk))->pluck('name')->all())->toBe(['internal.pdf', 'reply.pdf', 'spec.pdf', 'screen.png']);

    $ticket->comments()->where('is_internal', true)->update(['is_lead_only' => true]);
    expect(collect($ticket->attachmentGalleryFor($clerk))->pluck('name')->all())->toBe(['reply.pdf', 'spec.pdf', 'screen.png'])
        ->and(collect($ticket->attachmentGalleryFor($this->user))->pluck('name')->all())->toContain('internal.pdf');

    get(route('grp.tickets.attachments.show', ['ticket' => $ticket->reference, 'media' => $ticket->getMedia('ticket_images')->first()->ulid]))->assertOk();
    get(route('grp.json.ticket.controls', $ticket->id))->assertOk()->assertJsonCount(4, 'attachment_gallery');
});

test('zip attachments list their contents for the preview and still download on a plain open', function () {
    $directory = sys_get_temp_dir().'/ticket_zip_'.uniqid();
    mkdir($directory);
    $zip = new ZipArchive();
    $zip->open("$directory/logs.zip", ZipArchive::CREATE);
    $zip->addEmptyDir('logs');
    $zip->addFromString('logs/error.log', "boom\n");
    $zip->addFromString('readme.txt', 'hi');
    $zip->close();

    $ticket = StoreTicket::make()->action($this->group, [
        'subject' => 'Logs attached',
        'images'  => [new UploadedFile("$directory/logs.zip", 'logs.zip', null, null, true)],
    ]);
    $url = $ticket->ticketAttachments('grp.tickets.attachments.show')[0]['url'];

    get($url.'?contents=1')->assertOk()
        ->assertJsonPath('total', 3)
        ->assertJsonFragment(['name' => 'logs/', 'is_directory' => true])
        ->assertJsonFragment(['name' => 'logs/error.log', 'size' => 5, 'is_directory' => false]);

    expect(get($url)->assertOk()->headers->get('content-disposition'))->toStartWith('attachment');
});

test('rejected ticket files get readable messages that name the file', function () {
    $ticket = StoreTicket::make()->action($this->group, ['subject' => 'Readable upload errors']);

    $messageFor = function (array $files) use ($ticket): string {
        try {
            StoreTicketComment::make()->action($ticket, $this->user, ['images' => $files]);
        } catch (Illuminate\Validation\ValidationException $exception) {
            return collect($exception->errors())->flatten()->implode(' ');
        }

        return '';
    };

    expect($messageFor([UploadedFile::fake()->create('huge.pdf', 11 * 1024, 'application/pdf')]))
        ->toContain('"huge.pdf" is too big')
        ->not->toContain('images.0')
        ->and($messageFor([UploadedFile::fake()->createWithContent('notes.txt', "plain text\n")]))
        ->toContain('"notes.txt" cannot be attached')
        ->and($messageFor(array_map(fn (int $number) => UploadedFile::fake()->image("shot$number.png"), range(1, 6))))
        ->toContain('You can attach up to 5 files at a time.');
});

test('attachment previews are open to engineers, QA, lead engineers and the reporter only', function () {
    setPermissionsTeamId($this->group->id);
    $reporter  = User::factory()->create(['group_id' => $this->group->id]);
    $engineer  = User::factory()->create(['group_id' => $this->group->id]);
    $qa        = User::factory()->create(['group_id' => $this->group->id]);
    $colleague = User::factory()->create(['group_id' => $this->group->id]);
    $engineer->assignRole('help-desk-clerk');
    $qa->assignRole('qa');

    $ticket = StoreTicket::make()->action($this->group, [
        'subject'       => 'Screenshots inside',
        'reporter_type' => 'User',
        'reporter_id'   => $reporter->id,
        'images'        => [UploadedFile::fake()->createWithContent('proof.pdf', "%PDF-1.4\n%%EOF\n")],
    ]);
    $url = route('grp.tickets.attachments.show', ['ticket' => $ticket->reference, 'media' => $ticket->getMedia('ticket_attachments')->first()->ulid]);

    foreach ([$reporter, $engineer, $qa, $this->user] as $allowedViewer) {
        actingAs($allowedViewer);
        get($url)->assertOk();
        get(route('grp.json.ticket.controls', $ticket->id))->assertOk()->assertJsonPath('can_preview_attachments', true);
    }

    actingAs($colleague);
    get(route('grp.tickets.show', $ticket->reference))->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->where('can_preview_attachments', false)
    );
    get($url)->assertForbidden();
});

test('rar and 7z attachments are accepted and list their contents through bsdtar', function () {
    Process::fake([
        'bsdtar --version' => Process::result('bsdtar 3.7.2 - libarchive 3.7.2'),
        'bsdtar -tvf *'    => Process::result("drwxr-xr-x  0 1000   1000        0 Sep 15 10:00 logs/\n-rw-r--r--  0 1000   1000        5 Sep 15 10:00 logs/error log.txt\n"),
    ]);

    $ticket = StoreTicket::make()->action($this->group, [
        'subject' => 'Archives attached',
        'images'  => [
            UploadedFile::fake()->createWithContent('logs.rar', "Rar!\x1A\x07\x01\x00".str_repeat("\0", 64)),
            UploadedFile::fake()->createWithContent('logs.7z', "7z\xBC\xAF\x27\x1C\x00\x04".str_repeat("\0", 64)),
        ],
    ]);
    $urls = collect($ticket->ticketAttachments('grp.tickets.attachments.show'))->pluck('url', 'name');

    foreach (['logs.rar', 'logs.7z'] as $name) {
        get($urls[$name].'?contents=1')->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonFragment(['name' => 'logs/', 'size' => 0, 'is_directory' => true])
            ->assertJsonFragment(['name' => 'logs/error log.txt', 'size' => 5, 'is_directory' => false]);
        expect(get($urls[$name])->assertOk()->headers->get('content-disposition'))->toStartWith('attachment');
    }

    Process::fake(['bsdtar --version' => Process::result(exitCode: 127)]);

    get($urls['logs.rar'].'?contents=1')->assertStatus(422)
        ->assertJsonPath('message', 'This server cannot read RAR files yet. Ask an administrator to install libarchive-tools.');
});

test('assistant reads ticket attachments through MCP, within the ticket visibility rules', function () {
    $pdf = new Mpdf\Mpdf(['tempDir' => sys_get_temp_dir()]);
    $pdf->WriteHTML('<p>Invoice total 42.50 GBP</p>');

    $directory = sys_get_temp_dir().'/ticket_mcp_'.uniqid();
    mkdir($directory);
    $docx = new ZipArchive();
    $docx->open("$directory/notes.docx", ZipArchive::CREATE);
    $docx->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
    $docx->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Customer &amp; wants</w:t></w:r></w:p><w:p><w:r><w:t>a refund</w:t></w:r></w:p></w:body></w:document>');
    $docx->close();
    PhpOffice\PhpSpreadsheet\Cell\Cell::setValueBinder(new PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder());
    $spreadsheet = new PhpOffice\PhpSpreadsheet\Spreadsheet();
    $spreadsheet->getActiveSheet()->setTitle('Products')->fromArray([['Code', 'Cost'], ['TROUSER-01', 4.5]]);
    $spreadsheet->getActiveSheet()->setCellValue('B3', '=B2*2');
    $spreadsheet->createSheet()->setTitle('Order')->setCellValue('A4', 'ES');
    (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save("$directory/stock.xlsx");

    $ticket  = StoreTicket::make()->action($this->group, ['subject' => 'Read my files', 'images' => [UploadedFile::fake()->createWithContent('invoice.pdf', $pdf->OutputBinaryData())]]);
    $comment = StoreTicketComment::make()->action($ticket, $this->user, ['images' => [new UploadedFile("$directory/notes.docx", 'notes.docx', null, null, true), UploadedFile::fake()->image('shot.png', 4, 4)]]);
    $comment->update(['is_lead_only' => true]);
    $stock = StoreTicketComment::make()->action($ticket, $this->user, ['images' => [new UploadedFile("$directory/stock.xlsx", 'stock.xlsx', null, null, true)]]);

    $tool = fn (User $user, string $attachment) => AikuServer::actingAs($user)->tool(TicketAttachmentTool::class, ['reference' => strtolower($ticket->reference), 'attachment' => $attachment]);

    $tool($this->user, 'invoice.pdf')->assertOk()->assertSee('Invoice total 42.50 GBP');
    $tool($this->user, $ticket->getMedia('ticket_attachments')->first()->ulid)->assertOk()->assertSee('invoice.pdf');
    $tool($this->user, 'notes.docx')->assertOk()->assertSee(json_encode("Customer & wants\na refund"));
    $tool($this->user, 'shot.png')->assertOk()->assertSee(base64_encode(Storage::disk($comment->getMedia('ticket_images')->first()->disk)->get($comment->getMedia('ticket_images')->first()->getPathRelativeToRoot())));
    $tool($this->user, 'stock.xlsx')->assertOk()->assertSee(json_encode("## Sheet: Products\n1\tCode\tCost\n2\tTROUSER-01\t4.5\n3\t\t9\n\n## Sheet: Order\n4\tES"));
    $tool($this->user, 'missing.pdf')->assertHasErrors(['Attachment not found on this ticket.']);

    $qa = User::factory()->create(['group_id' => $this->group->id]);
    $qa->assignRole('qa');
    $tool($qa, 'invoice.pdf')->assertOk();
    $tool($qa, 'notes.docx')->assertHasErrors(['Attachment not found on this ticket.']);

    $ticket->update(['is_confidential' => true]);
    $tool($qa, 'invoice.pdf')->assertHasErrors(['Ticket not found or not visible to you.']);
    expect($stock)->toBeInstanceOf(TicketComment::class);
});

test('a file uploaded through a signed link is attached to a held pending deploy comment and can be read back', function () {
    Http::fake(['api.github.com/*' => Http::response(['status' => 'ahead'])]);
    $ticket = StoreTicket::make()->action($this->group, ['subject' => 'Attach by link']);
    UpdateTicket::make()->action($ticket, ['status' => TicketStatusEnum::IN_PROGRESS->value, 'assignee_id' => $this->user->id]);
    $png = UploadedFile::fake()->image('proof.png', 40, 30);
    $bytes = file_get_contents($png->getRealPath());

    $response   = AikuServer::actingAs($this->user)->tool(TicketUploadLinkTool::class, [])->assertOk();
    $link       = json_decode((fn () => $this->content()[0])->call($response), true);

    post(str_replace('signature=', 'signature=x', $link['upload_url']), ['file' => $png])->assertForbidden();
    post($link['upload_url'], ['file' => UploadedFile::fake()->create('evil.php', 1)], ['Accept' => '*/*'])->assertStatus(422)->assertJsonValidationErrors('file');
    post($link['upload_url'], ['file' => $png])->assertOk()->assertJson(['upload_id' => $link['upload_id'], 'name' => 'proof.png']);
    post($link['upload_url'], ['file' => $png])->assertStatus(409);

    $stranger = User::factory()->create(['group_id' => $this->group->id]);
    $stranger->assignRole('help-desk-supervisor');
    AikuServer::actingAs($stranger)->tool(TicketWriteTool::class, ['reference' => $ticket->reference, 'comment' => 'mine now', 'uploads' => [$link['upload_id']]])->assertHasErrors();

    AikuServer::actingAs($this->user)->tool(TicketWriteTool::class, ['reference' => $ticket->reference, 'status' => 'pending_deploy', 'commit' => 'f194aff213', 'comment' => 'Fixed, see screenshot', 'uploads' => [$link['upload_id']]])
        ->assertOk()->assertSee('held_comment');

    $held = $ticket->deployComment()->sole();
    expect($held->getMedia('ticket_images')->sole()->name)->toBe('proof.png');
    AikuServer::actingAs($this->user)->tool(TicketsTool::class, ['reference' => $ticket->reference])->assertOk()->assertSee('Fixed, see screenshot');
    AikuServer::actingAs($this->user)->tool(TicketAttachmentTool::class, ['reference' => $ticket->reference, 'attachment' => 'proof.png'])->assertOk()->assertSee(base64_encode($bytes));

    AikuServer::actingAs($this->user)->tool(TicketWriteTool::class, ['reference' => $ticket->reference, 'status' => 'pending_deploy', 'commit' => 'f194aff213', 'comment' => 'Second try', 'uploads' => [$link['upload_id']]])->assertHasErrors();
    AikuServer::actingAs($this->user)->tool(TicketWriteTool::class, ['reference' => $ticket->reference, 'status' => 'pending_deploy', 'commit' => 'f194aff213', 'comment' => 'Second try'])
        ->assertOk()->assertSee('was replaced');

    $last = json_decode((fn () => $this->content()[0])->call(AikuServer::actingAs($this->user)->tool(TicketUploadLinkTool::class, [])), true);
    post($last['upload_url'], ['file' => $png])->assertOk();
    AikuServer::actingAs($this->user)->tool(TicketWriteTool::class, ['reference' => $ticket->reference, 'ask_qa' => 'anyone', 'comment' => 'check', 'uploads' => [$last['upload_id']]])->assertHasErrors();
    AikuServer::actingAs($this->user)->tool(TicketWriteTool::class, ['reference' => $ticket->reference, 'acting_as' => $stranger->username, 'comment' => 'on behalf', 'uploads' => [$last['upload_id']]])->assertOk()->assertSee('"attached":1');

    $ticket->refresh()->update(['status' => TicketStatusEnum::IN_PROGRESS]);
    AikuServer::actingAs($this->user)->tool(TicketsTool::class, ['reference' => $ticket->reference])->assertOk()->assertDontSee('held_comment');
});

test('opening a ticket costs the same queries whether its thread has one comment with screenshots or many', function () {
    $ticket = StoreTicket::make()->action($this->group, ['subject' => 'A long thread with screenshots']);
    $queriesToOpen = function () use ($ticket): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        get(route('grp.tickets.show', $ticket->reference))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    StoreTicketComment::make()->action($ticket, $this->user, ['body' => 'First', 'images' => [UploadedFile::fake()->image('one.png')]]);
    $queriesToOpen();
    $queriesWithOneComment = $queriesToOpen();

    foreach (['Second', 'Third', 'Fourth'] as $body) {
        StoreTicketComment::make()->action($ticket, $this->user, ['body' => $body, 'images' => [UploadedFile::fake()->image('more.png')]]);
    }

    expect($queriesToOpen())->toBe($queriesWithOneComment);
});

test('a workbook with a width on every column up to the last one is read only as wide as its data', function () {
    $path        = sys_get_temp_dir().'/wide_'.uniqid().'.xlsx';
    $spreadsheet = new PhpOffice\PhpSpreadsheet\Spreadsheet();
    $spreadsheet->getActiveSheet()->fromArray([['Code', 'Cost'], ['TROUSER-01', 4177348.82]]);
    (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($path);

    $zip = new ZipArchive();
    $zip->open($path);
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    expect(substr_count($sheet, '<sheetData>'))->toBe(1);
    $zip->addFromString('xl/worksheets/sheet1.xml', str_replace('<sheetData>', '<cols><col min="2" max="16384" width="12" customWidth="1"/></cols><sheetData>', $sheet));
    $zip->close();

    expect(PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->getHighestColumn())->toBe('B')
        ->and(Maatwebsite\Excel\Facades\Excel::toCollection(null, $path)->first()->toArray())->toBe([['Code', 'Cost'], ['TROUSER-01', 4177348.82]])
        ->and((fn () => $this->spreadsheetText(file_get_contents($path), 'xlsx'))->call(new TicketAttachmentTool()))->toBe("## Sheet: Worksheet\n1\tCode\tCost\n2\tTROUSER-01\t4177348.82");

    unlink($path);
});

test('codes that look like powers of ten and words after an equals sign keep their characters in exports and CSV files', function () {
    $export = new class () implements Maatwebsite\Excel\Concerns\FromArray, Maatwebsite\Excel\Concerns\ShouldAutoSize {
        public function array(): array
        {
            return [['14E19', '=see email', '=5m', '=TBC,', '=1+1', '12.5']];
        }
    };
    $path = sys_get_temp_dir().'/codes_'.uniqid();
    file_put_contents("$path.xlsx", Maatwebsite\Excel\Facades\Excel::raw($export, Maatwebsite\Excel\Excel::XLSX));
    file_put_contents("$path.csv", "14E19,=see email,=5m,\"=TBC,\",=1+1,12.5\n");

    $expected = [['14E19', '=see email', '=5m', '=TBC,', '=1+1', 12.5]];

    expect(PhpOffice\PhpSpreadsheet\IOFactory::load("$path.xlsx")->getActiveSheet()->toArray(null, false, false))->toBe($expected)
        ->and(PhpOffice\PhpSpreadsheet\IOFactory::load("$path.xlsx")->getActiveSheet()->getCell('E1')->isFormula())->toBeTrue()
        ->and(PhpOffice\PhpSpreadsheet\IOFactory::load("$path.csv")->getActiveSheet()->toArray(null, false, false))->toBe($expected)
        ->and(Maatwebsite\Excel\Facades\Excel::toCollection(null, "$path.csv")->first()->toArray())->toBe($expected);

    unlink("$path.xlsx");
    unlink("$path.csv");
});
