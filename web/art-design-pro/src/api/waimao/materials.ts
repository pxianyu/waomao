import request from '@/utils/http'

export interface Material {
  id: number
  name: string
  extension: string
  mime: string
  size: number
  created_at: string
  group_id: number
}

export interface MaterialGroup {
  id: number
  name: string
}

export function fetchMaterials(params: {
  page: number
  keyword: string
  extensions: string
  group_id: number
}) {
  return request.get<{ records: Material[]; total: number; groups: MaterialGroup[] }>({
    url: '/api/materials',
    params
  })
}

export function uploadMaterial(file: File, groupId: number) {
  const data = new FormData()
  data.append('file', file)
  data.append('group_id', String(groupId))
  return request.post<Material>({ url: '/api/materials/upload', data })
}

export function downloadMaterial(item: Material, thumbnail = false) {
  return request.download({
    url: '/api/materials/download',
    params: { id: item.id },
    fallbackFilename: item.name,
    showErrorMessage: !thumbnail
  })
}

export function deleteMaterial(id: number) {
  return request.post({ url: '/api/materials/delete', params: { id } })
}

export function saveMaterialGroup(id: number, name: string) {
  return request.post<MaterialGroup>({ url: '/api/materials/groups/save', params: { id, name } })
}

export function updateMaterial(params: { id: number; name?: string; group_id?: number }) {
  return request.post({ url: '/api/materials/update', params })
}
