<?php

namespace App\Http\Requests\Console;

use App\Domain\Content\Models\Post;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePostPhotosRequest extends FormRequest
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
        /** @var Post $post */
        $post = $this->route('post');
        $room = max(0, Post::MAX_PHOTOS - $post->getMedia('photos')->count());

        return [
            'photos' => ['required', 'array', 'min:1', 'max:'.$room],
            'photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photos.max' => __('content.errors.too_many_photos', ['max' => Post::MAX_PHOTOS]),
        ];
    }
}
