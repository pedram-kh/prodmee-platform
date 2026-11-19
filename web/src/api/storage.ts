// Browser uploads straight to storage (P1-04, D4, P2 = A). The API hands out a signed POST form
// (`url` and `fields`, bound to one key, the declared type and a size range); the file is posted
// to storage, never through the API. XHR, because fetch cannot report upload progress. This file
// is in src/api/, the only place network calls may be made (02-CONVENTIONS).

export interface StorageForm {
  url: string
  fields: Record<string, string>
}

export class StorageUploadError extends Error {
  constructor(
    readonly status: number,
    readonly aborted = false,
  ) {
    super(aborted ? 'upload aborted' : `storage answered ${status}`)
  }
}

/**
 * Posts the form fields, then the file as `file` (S3 requires it last). Resolves on a 2xx answer;
 * rejects with StorageUploadError otherwise, or when aborted. `onProgress` gets 0–100.
 */
export function uploadToStorage(
  form: StorageForm,
  file: Blob,
  onProgress?: (percent: number) => void,
  signal?: AbortSignal,
): Promise<void> {
  return new Promise((resolve, reject) => {
    const body = new FormData()
    for (const [name, value] of Object.entries(form.fields)) body.append(name, value)
    body.append('file', file)

    const xhr = new XMLHttpRequest()
    xhr.open('POST', form.url)
    xhr.upload.addEventListener('progress', (event) => {
      if (event.lengthComputable && onProgress) {
        onProgress(Math.min(100, Math.round((event.loaded / event.total) * 100)))
      }
    })
    xhr.addEventListener('load', () => {
      if (xhr.status >= 200 && xhr.status < 300) {
        onProgress?.(100)
        resolve()
      } else {
        reject(new StorageUploadError(xhr.status))
      }
    })
    xhr.addEventListener('error', () => reject(new StorageUploadError(0)))
    xhr.addEventListener('abort', () => reject(new StorageUploadError(0, true)))
    if (signal) {
      if (signal.aborted) {
        reject(new StorageUploadError(0, true))
        return
      }
      signal.addEventListener('abort', () => xhr.abort(), { once: true })
    }
    xhr.send(body)
  })
}

/**
 * PUT one part of a video's multipart upload to its presigned URL (P2-05, D-B6), with `tries`
 * attempts; resolves to the part's ETag, which the bucket's CORS rule exposes.
 */
export async function putPart(
  url: string,
  body: Blob,
  signal: AbortSignal,
  tries = 3,
): Promise<string> {
  for (let attempt = 1; ; attempt++) {
    try {
      const response = await fetch(url, { method: 'PUT', body, signal })
      const etag = response.headers.get('ETag')
      if (response.ok && etag) return etag
      if (attempt >= tries) throw new StorageUploadError(response.status, false)
    } catch (e) {
      if (signal.aborted || attempt >= tries) throw e
    }
    await new Promise((resolve) => setTimeout(resolve, 500 * attempt))
  }
}
