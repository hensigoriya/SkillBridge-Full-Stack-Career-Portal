export class ApiError extends Error {
  status: number;
  constructor(message: string, status: number) { super(message); this.status = status; }
}

export async function api<T>(path: string, options: RequestInit = {}): Promise<T> {
  const response = await fetch(`/api/skillbridge/${path}`, {
    ...options,
    headers: options.body instanceof FormData ? options.headers : { "Content-Type": "application/json", ...options.headers },
  });
  const data = await response.json().catch(() => ({ error: "Unexpected server response." })) as { error?: string } & Record<string, unknown>;
  if (!response.ok) throw new ApiError(data.error || "Request failed.", response.status);
  return data as T;
}
