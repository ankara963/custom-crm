<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;

final class LeadIntake
{
    public const BUREAUS = ['experian', 'equifax', 'transunion'];

    public const DOCUMENTS = ['id_document', 'proof_of_address'];

    /** @param  array<string, UploadedFile>  $files */
    public function __construct(#[\SensitiveParameter] private array $details, private array $files)
    {
        $this->details['ssn'] = str_replace('-', '', $details['ssn']);
        foreach (self::BUREAUS as $bureau) {
            if (! isset($details[$bureau]['username'])) {
                unset($this->details[$bureau]);
            }
        }
    }

    /** @return array{fileKb:int,totalKb:int} */
    public static function uploadLimits(): array
    {
        // Leave room for both sets of notes, contact fields and multipart boundaries.
        return DocumentUpload::limits(fileCount: count(self::DOCUMENTS), overheadKb: 64);
    }

    public static function directory(string $generation): string
    {
        return 'lead-intake/'.$generation;
    }

    public function fingerprint(): string
    {
        $data = $this->details;
        foreach ($this->files as $field => $file) {
            $data[$field] = hash_file('sha256', $file->getRealPath());
        }

        return hash_hmac('sha256', json_encode(Arr::sortRecursive($data), JSON_THROW_ON_ERROR), config('app.key'));
    }

    /** @return array<string, mixed> */
    public function store(string $generation): array
    {
        $attachments = [];
        foreach (self::DOCUMENTS as $field) {
            if (isset($this->files[$field])) {
                $attachments[$field] = $this->storeDocument($generation, $field, $this->files[$field]);
            }
        }

        return [...$this->details, 'attachments' => $attachments];
    }

    /** @return array{key:string, digest:string} */
    private function storeDocument(string $generation, string $field, UploadedFile $file): array
    {
        $key = (string) Str::uuid();
        $path = self::directory($generation).'/'.$key;
        $disk = Storage::disk('client-documents');
        $encrypted = Crypt::encryptString($file->getContent());
        DB::afterRollBack(fn () => $disk->delete($path));
        try {
            $stored = $disk->put($path, $encrypted, 'private') && $disk->size($path) === strlen($encrypted);
        } catch (FilesystemException) {
            $stored = false;
        }
        if (! $stored) {
            throw ValidationException::withMessages([$field => 'Could not save this document. Retry the upload.']);
        }

        return ['key' => $key, 'digest' => hash('sha256', $encrypted)];
    }
}
