<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\IssueCluster;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Editing a cluster changes its title and its root cause only: its scope and its company are what its tickets were
 * checked against when they joined, and moving it would leave every pairing unchecked.
 */
class UpdateIssueClusterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $cluster = $this->route('cluster');

        return $cluster instanceof IssueCluster && ($this->user()?->can('update', $cluster) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:180'],
            'root_cause' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('requests.cluster');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
