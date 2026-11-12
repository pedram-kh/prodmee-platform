// Reads the machine-readable code from the API's error envelope (04-API-DESIGN "Errors").

export function errorCode(data: unknown): string | null {
  if (typeof data !== 'object' || data === null || !('error' in data)) return null
  const error = (data as { error: unknown }).error
  if (typeof error !== 'object' || error === null || !('code' in error)) return null
  const code = (error as { code: unknown }).code
  return typeof code === 'string' ? code : null
}

/** The translation key under `errors.` for an API error code. */
export function errorMessageKey(data: unknown, status: number): string {
  switch (errorCode(data)) {
    case 'last_owner':
      return 'errors.lastOwner'
    case 'already_member':
      return 'errors.alreadyMember'
    case 'member_disabled':
      return 'errors.memberDisabled'
    case 'invitation_pending':
      return 'errors.invitationPending'
    case 'invitation_closed':
      return 'errors.invitationClosed'
    case 'rate_limited':
      return 'errors.rateLimited'
    case 'forbidden':
      return 'errors.forbidden'
    case 'validation_failed':
      return 'errors.invalid'
    default:
      return status === 429 ? 'errors.rateLimited' : 'errors.generic'
  }
}
