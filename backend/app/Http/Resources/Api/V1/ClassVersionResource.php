<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClassVersionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'created_by_type' => $this->created_by_type,
            'created_by_id' => $this->created_by_id,
            'updated_by_type' => $this->updated_by_type,
            'updated_by_id' => $this->updated_by_id,
            'class_id' => $this->class_id,
            'school_id' => $this->school_id,
            'district_id' => $this->district_id,
            'version_id' => $this->version_id,
            'name' => $this->name,
            'bn_name' => $this->bn_name,
            'is_active' => $this->is_active,
            'class' => new ClassResource($this->whenLoaded('schoolClass')),
            // name/bn_name are just "Bangla"/"English" (see
            // ClassVersion::name()) — indistinguishable across schools
            // nationally, so a school_id-less actor (e.g. national_admin,
            // whose requests TenantScope leaves unrestricted) needs the
            // school itself to tell two otherwise-identical class_versions
            // rows apart in a dropdown.
            'school' => new SchoolResource($this->whenLoaded('school')),
            'subjects' => SubjectResource::collection($this->whenLoaded('subjects')),
            'shifts' => ShiftResource::collection($this->whenLoaded('shifts')),
        ];
    }
}
