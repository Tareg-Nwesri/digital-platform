<?php

namespace App\Http\Requests\Console;

use App\Domain\Content\Models\Post;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePostDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $post = $this->route('post');

        return $post instanceof Post && $this->user()->can('update', $post);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'document' => ['required', 'file', 'max:20480', 'extensions:'.implode(',', Post::DOCUMENT_EXTENSIONS), 'mimes:'.implode(',', Post::DOCUMENT_EXTENSIONS)],
            'title' => ['nullable', 'string', 'max:160'],
        ];
    }
}
