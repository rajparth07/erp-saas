<?php

use App\Domain\Attachments\Actions\AttachmentDownloadUrl;
use App\Domain\Attachments\Actions\StoreAttachment;
use App\Domain\Attachments\Enums\AttachmentCategory;
use App\Domain\Attachments\Models\Attachment;
use App\Domain\Identity\Enums\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Audit\Enums\ParcelStatus;
use Tests\Fixtures\Audit\Models\Parcel;
use Tests\Fixtures\Audit\Policies\ParcelPolicy;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

afterEach(fn () => File::deleteDirectory($this->root));

beforeEach(function (): void {
    // A real private disk in a temporary folder (Storage::fake would replace the signed links
    // under test with a stub).
    $this->root = storage_path('framework/testing/attachments-'.bin2hex(random_bytes(4)));
    config(['filesystems.disks.attachments.root' => $this->root]);
    Storage::forgetDisk('attachments');
    Gate::policy(Parcel::class, ParcelPolicy::class);

    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
    [$this->b, $this->ownerB] = Tenancy::tenantWithOwner('bravo');
    $this->parcel = Tenancy::as($this->a, fn () => Parcel::query()->create(['reference' => 'P-1', 'status' => ParcelStatus::Draft]));
});

function pdf(string $name = 'label.pdf', int $kb = 10): UploadedFile
{
    $content = "%PDF-1.4\n".str_repeat('0', max(0, $kb * 1024 - 20))."\n%%EOF";

    return UploadedFile::fake()->createWithContent($name, $content);
}

function store(mixed $test, UploadedFile $file, AttachmentCategory $category = AttachmentCategory::Label): Attachment
{
    return Tenancy::as($test->a, fn () => app(StoreAttachment::class)->handle($file, $test->parcel, $category, $test->owner));
}

it('stores the file privately under the business folder with a random name and checksum', function (): void {
    $file = pdf('Customer Label.pdf');
    $attachment = store($this, $file);

    expect($attachment->path)->toStartWith("tenants/{$this->a->ulid}/label/".now()->format('Y/m').'/')
        ->and($attachment->path)->not->toContain('Customer')
        ->and($attachment->path)->toEndWith('.pdf')
        ->and($attachment->original_name)->toBe('Customer Label.pdf')
        ->and($attachment->mime_type)->toBe('application/pdf')
        ->and($attachment->checksum_sha256)->toBe(hash_file('sha256', $file->getRealPath()))
        ->and($attachment->uploaded_by)->toBe($this->owner->id)
        ->and($attachment->attachable_id)->toBe($this->parcel->id);

    Storage::disk('attachments')->assertExists($attachment->path);
    expect(Storage::disk('attachments')->getVisibility($attachment->path))->toBe('private');
});

it('rejects file types the category does not allow', function (): void {
    store($this, UploadedFile::fake()->image('photo.png'), AttachmentCategory::Label);
})->throws(ValidationException::class);

it('rejects a file whose content does not match its extension', function (): void {
    store($this, UploadedFile::fake()->createWithContent('label.pdf', '<?php echo "not a pdf";'));
})->throws(ValidationException::class);

it('rejects executable and unknown types in every category', function (string $name): void {
    store($this, UploadedFile::fake()->createWithContent($name, 'MZ binary'), AttachmentCategory::Report);
})->with(['run.exe', 'page.html', 'script.php', 'image.svg'])->throws(ValidationException::class);

it('rejects files over the size limit', function (): void {
    config(['attachments.max_kilobytes' => 20]);

    store($this, pdf(kb: 30));
})->throws(ValidationException::class);

it('refuses to attach to another business\'s record', function (): void {
    Tenancy::as($this->b, fn () => app(StoreAttachment::class)->handle(pdf(), $this->parcel, AttachmentCategory::Label, $this->ownerB));
})->throws(ValidationException::class);

it('removes the stored file if the record cannot be saved', function (): void {
    $parcel = new Parcel(['reference' => 'P-unsaved', 'status' => ParcelStatus::Draft]);
    $parcel->tenant_id = $this->a->id;

    try {
        Tenancy::as($this->a, fn () => app(StoreAttachment::class)->handle(pdf(), $parcel, AttachmentCategory::Label, $this->owner));
    } catch (Throwable) {
    }

    expect(Storage::disk('attachments')->allFiles())->toBe([]);
});

it('sends permitted users to a short-lived signed link', function (): void {
    $attachment = store($this, pdf());

    $location = $this->actingAs($this->owner)->get("/app/alpha/attachments/{$attachment->ulid}")->assertRedirect()->headers->get('Location');

    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);
    expect((int) $query['expires'])->toBeLessThanOrEqual(now()->addMinutes(10)->getTimestamp())
        ->and($query)->toHaveKey('signature');

    $this->get((string) $location)->assertOk();
});

it('stops serving the link once it expires', function (): void {
    $attachment = store($this, pdf());
    $url = Tenancy::as($this->a, fn () => app(AttachmentDownloadUrl::class)->handle($attachment));

    $this->travel(11)->minutes();

    $this->get($url)->assertForbidden();
});

it('refuses tampered links', function (): void {
    $attachment = store($this, pdf());
    $url = Tenancy::as($this->a, fn () => app(AttachmentDownloadUrl::class)->handle($attachment));

    $this->get(str_replace('/label/', '/invoice/', $url))->assertForbidden();
});

it('refuses users who may not view the record', function (): void {
    $attachment = store($this, pdf());
    $inspector = Tenancy::memberWithRole($this->a, SystemRole::QcInspector);

    $this->actingAs($inspector)->get("/app/alpha/attachments/{$attachment->ulid}")->assertForbidden();
});

it('returns 404 for another business\'s file', function (): void {
    $attachment = store($this, pdf());

    $this->actingAs($this->ownerB)->get("/app/bravo/attachments/{$attachment->ulid}")->assertNotFound();
});

it('hides storage details when serialised', function (): void {
    $attachment = store($this, pdf());

    expect($attachment->toArray())->not->toHaveKeys(['path', 'disk']);
});
