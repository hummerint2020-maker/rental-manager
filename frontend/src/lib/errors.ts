import { ApiError } from '../api';

export type Problem = { message: string; requestId: string | null };
type Listener = (problem: Problem) => void;

const listeners = new Set<Listener>();

export function onProblem(listener: Listener): () => void {
  listeners.add(listener);
  return () => listeners.delete(listener);
}

/** Sends an unexpected failure to the global toast, with the request id support asks for. */
export function reportProblem(error: unknown, fallback: string): void {
  const problem: Problem =
    error instanceof ApiError
      ? { message: error.message || fallback, requestId: error.requestId }
      : { message: fallback, requestId: null };
  listeners.forEach((listener) => listener(problem));
}

/** The server's localized message for a failure shown inline, or the fallback. */
export function messageOf(error: unknown, fallback: string): string {
  return error instanceof ApiError && error.message ? error.message : fallback;
}
