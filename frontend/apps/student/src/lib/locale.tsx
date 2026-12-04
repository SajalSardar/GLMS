import { createContext, useCallback, useContext, useMemo, useState, type ReactNode } from 'react'
import { getCommonStrings, type CommonStrings, type Locale } from '@nep/i18n'

const LOCALE_STORAGE_KEY = 'nep.studentLocale'
// Pre-rename key (the app used to be called TTLA). Read as a fallback so a
// returning visitor's saved Bangla preference isn't silently lost just
// because the storage prefix changed.
const LEGACY_LOCALE_STORAGE_KEY = 'ttla.studentLocale'

function isLocale(value: string | null): value is Locale {
  return value === 'en' || value === 'bn'
}

function getStoredLocale(): Locale {
  const stored = localStorage.getItem(LOCALE_STORAGE_KEY)
  if (isLocale(stored)) return stored

  const legacy = localStorage.getItem(LEGACY_LOCALE_STORAGE_KEY)
  if (isLocale(legacy)) {
    localStorage.setItem(LOCALE_STORAGE_KEY, legacy)
    return legacy
  }

  return 'en'
}

function storeLocale(locale: Locale): void {
  localStorage.setItem(LOCALE_STORAGE_KEY, locale)
}

export interface LocaleContextValue {
  locale: Locale
  setLocale: (locale: Locale) => void
  t: CommonStrings
}

const LocaleContext = createContext<LocaleContextValue | null>(null)

export function LocaleProvider({ children }: { children: ReactNode }) {
  // Default is 'en' — first-time visitors with no stored preference see
  // English; switching to Bangla (and bilingual database content following
  // it) is an explicit opt-in via the header's language switcher.
  const [locale, setLocaleState] = useState<Locale>(() => getStoredLocale())

  const setLocale = useCallback((next: Locale) => {
    storeLocale(next)
    setLocaleState(next)
  }, [])

  const value = useMemo<LocaleContextValue>(
    () => ({ locale, setLocale, t: getCommonStrings(locale) }),
    [locale, setLocale],
  )

  return <LocaleContext.Provider value={value}>{children}</LocaleContext.Provider>
}

export function useLocale(): LocaleContextValue {
  const context = useContext(LocaleContext)

  if (!context) {
    throw new Error('useLocale must be used within a LocaleProvider')
  }

  return context
}
