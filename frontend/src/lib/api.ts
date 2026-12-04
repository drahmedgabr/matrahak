const API_BASE_URL = (import.meta.env.VITE_API_BASE_URL ?? '/api/v1').replace(/\/$/, '')

export class ApiError extends Error {
  constructor(
    message: string,
    public readonly status: number,
    public readonly errors?: Record<string, string[]>,
  ) {
    super(message)
    this.name = 'ApiError'
  }
}

export async function apiRequest<T>(path: string, init?: RequestInit): Promise<T> {
  const response = await fetch(`${API_BASE_URL}/${path.replace(/^\//, '')}`, {
    ...init,
    headers: {
      Accept: 'application/json',
      ...(init?.body ? { 'Content-Type': 'application/json' } : {}),
      ...init?.headers,
    },
    credentials: 'include',
  })

  const payload: unknown = await response.json().catch(() => null)
  if (!response.ok) {
    const data = payload as { message?: string; errors?: Record<string, string[]> } | null
    throw new ApiError(data?.message ?? 'حصلت مشكلة، حاول تاني.', response.status, data?.errors)
  }

  return payload as T
}
