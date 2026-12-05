import type { ClassVersion } from '@nep/api-client'

// A class_version's own name/bn_name is just "Bangla"/"English" (proxied
// from the national Version catalog — see ClassVersion::name() on the
// backend) — indistinguishable once more than one school's row appears
// in the same list, which happens whenever the acting user has no
// school_id of their own (e.g. national_admin: TenantScope only narrows
// a request down to one school for an actor that has one). Same "X • Y"
// disambiguation convention as schoolLabel() in schoolOptions.ts.
export function classVersionLabel(classVersions: ClassVersion[], classVersion: ClassVersion): string {
  const distinctSchoolIds = new Set(classVersions.map((version) => version.school_id))
  if (distinctSchoolIds.size <= 1) return classVersion.name

  return classVersion.school ? `${classVersion.name} • ${classVersion.school.name}` : classVersion.name
}
