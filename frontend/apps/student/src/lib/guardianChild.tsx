import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'
import { useAuth } from '@nep/auth'

const SELECTED_CHILD_STORAGE_KEY = 'nep.student.selectedChildId'
// Pre-rename key (the app used to be called TTLA). Read as a fallback so a
// returning guardian's selected child isn't silently lost just because the
// storage prefix changed.
const LEGACY_SELECTED_CHILD_STORAGE_KEY = 'ttla.student.selectedChildId'

function getStoredChildId(): number | null {
  const raw = localStorage.getItem(SELECTED_CHILD_STORAGE_KEY)
  if (raw !== null) return Number(raw)

  const legacy = localStorage.getItem(LEGACY_SELECTED_CHILD_STORAGE_KEY)
  if (legacy !== null) {
    localStorage.setItem(SELECTED_CHILD_STORAGE_KEY, legacy)
    return Number(legacy)
  }

  return null
}

export interface GuardianChildContextValue {
  selectedChildId: number | null
  setSelectedChildId: (studentProfileId: number | null) => void
}

const GuardianChildContext = createContext<GuardianChildContextValue | null>(null)

// Which of a guardian's linked children the dashboard is currently
// scoped to — student-portal-local (not part of the shared @nep/auth
// package, which the teacher/management apps also use and have no
// concept of "child selection" at all). Cleared automatically when the
// session's own token goes away, so a stale child selection never
// survives into a different person's later login on the same browser.
export function GuardianChildProvider({ children }: { children: ReactNode }) {
  const { token } = useAuth()
  const [selectedChildId, setSelectedChildIdState] = useState<number | null>(() => getStoredChildId())

  useEffect(() => {
    if (token === null) {
      localStorage.removeItem(SELECTED_CHILD_STORAGE_KEY)
      setSelectedChildIdState(null)
    }
  }, [token])

  const setSelectedChildId = useCallback((studentProfileId: number | null) => {
    if (studentProfileId === null) {
      localStorage.removeItem(SELECTED_CHILD_STORAGE_KEY)
    } else {
      localStorage.setItem(SELECTED_CHILD_STORAGE_KEY, String(studentProfileId))
    }
    setSelectedChildIdState(studentProfileId)
  }, [])

  const value = useMemo<GuardianChildContextValue>(
    () => ({ selectedChildId, setSelectedChildId }),
    [selectedChildId, setSelectedChildId],
  )

  return <GuardianChildContext.Provider value={value}>{children}</GuardianChildContext.Provider>
}

export function useGuardianChild(): GuardianChildContextValue {
  const context = useContext(GuardianChildContext)

  if (!context) {
    throw new Error('useGuardianChild must be used within a GuardianChildProvider')
  }

  return context
}
