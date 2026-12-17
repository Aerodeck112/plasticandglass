<?php

namespace App\Http\Requests\Forms;

use App\Services\Forms\FormRepository;
use App\Services\Forms\FormSchema;
use App\Services\Forms\FormValidator;
use App\Services\Forms\Uploads\TempUpload;
use App\Services\Forms\Uploads\TempUploadStore;
use App\Services\Forms\Uploads\UploadRejected;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

/**
 * Validates a public form submission against its schema (form_definitions). Nothing sent by the browser is
 * trusted: values are cleaned, options are checked against the allow-list, hidden conditional fields are dropped
 * and files are counted from the server-side temporary bucket.
 */
class SubmitFormRequest extends FormRequest
{
    protected ?FormSchema $schema = null;

    /** @var array<string, mixed>|null */
    protected ?array $cleaned = null;

    public function authorize(): bool
    {
        return true;
    }

    public function schema(): FormSchema
    {
        return $this->schema ??= app(FormRepository::class)->findOrFail((string) $this->route('form'));
    }

    protected function prepareForValidation(): void
    {
        $this->errorBag = 'form_'.$this->schema()->key;
    }

    /**
     * Cleaned values of the visible fields only.
     *
     * @return array<string, mixed>
     */
    public function cleaned(): array
    {
        return $this->cleaned ??= app(FormValidator::class)->clean($this->schema(), $this->except(array_column($this->schema()->fileFields(), 'name')));
    }

    /**
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return $this->cleaned();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return app(FormValidator::class)->rules($this->schema(), $this->cleaned());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return app(FormValidator::class)->messages($this->schema());
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return app(FormValidator::class)->attributes($this->schema());
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $store = app(TempUploadStore::class);
            $schema = $this->schema();

            foreach ($schema->fileFields() as $field) {
                $name = $field['name'];

                // No-JS fallback: files posted with the form go through the same pipeline as async uploads.
                foreach ($this->directFiles($name) as $file) {
                    try {
                        $store->put($this->session(), $schema, $field, $file);
                    } catch (UploadRejected $e) {
                        $validator->errors()->add($name, $e->getMessage());
                    }
                }

                $count = $store->for($this->session(), $schema->key, $name)->count();
                $min = max((int) ($field['min_files'] ?? 0), $field['required'] ? 1 : 0);
                $max = max(1, (int) ($field['max_files'] ?? 1));

                if ($count < $min) {
                    $validator->errors()->add($name, $min === 1
                        ? __('forms.upload.required')
                        : __('forms.upload.min', ['min' => $min, 'count' => $count]));
                } elseif ($count > $max) {
                    $validator->errors()->add($name, trans_choice('forms.upload.too_many', $max, ['max' => $max]));
                }
            }
        });
    }

    /**
     * @return array<int, UploadedFile>
     */
    protected function directFiles(string $name): array
    {
        $files = $this->file($name);
        $files = is_array($files) ? $files : ($files ? [$files] : []);

        return array_values(array_filter($files, fn ($file) => $file instanceof UploadedFile));
    }

    /**
     * Files that will be attached to the lead (already sanitised, from the visitor's bucket).
     *
     * @return Collection<int, TempUpload>
     */
    public function uploads(): Collection
    {
        return app(TempUploadStore::class)->for($this->session(), $this->schema()->key);
    }

    protected function getRedirectUrl(): string
    {
        $url = $this->redirector->getUrlGenerator()->previous();

        return strtok($url, '#').'#form-'.$this->schema()->key;
    }

    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        // Lets the renderer know which form on the page the old input belongs to.
        $this->merge(['_form' => $this->schema()->key]);

        parent::failedValidation($validator);
    }
}
