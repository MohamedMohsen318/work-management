<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ClusterScope;
use App\Enums\ClusterStatus;
use App\Models\IssueCluster;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A new recurrence cluster: a title, a scope, the company a company cluster belongs to, and an optional root cause. */
class StoreIssueClusterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', IssueCluster::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:180'],
            'scope' => ['required', Rule::enum(ClusterScope::class)],
            'company_id' => ['nullable', 'integer', 'exists:companies,id', 'required_if:scope,'.ClusterScope::Company->value],
            'root_cause' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', Rule::enum(ClusterStatus::class)],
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
