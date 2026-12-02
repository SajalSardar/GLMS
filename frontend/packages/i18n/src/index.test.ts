import { describe, expect, it } from 'vitest'
import { getCommonStrings, pickLocalized } from './index'

describe('getCommonStrings', () => {
  it('defaults to English', () => {
    expect(getCommonStrings()['dashboard.statusOk']).toBe('Connected')
  })

  it('returns Bangla strings when requested', () => {
    expect(getCommonStrings('bn')['dashboard.statusOk']).toBe('সংযুক্ত')
  })
})

describe('pickLocalized', () => {
  it('prefers the English name in en locale', () => {
    expect(pickLocalized('en', 'Mathematics', 'গণিত')).toBe('Mathematics')
  })

  it('prefers the Bangla name in bn locale', () => {
    expect(pickLocalized('bn', 'Mathematics', 'গণিত')).toBe('গণিত')
  })

  it('falls back to Bangla in en locale when the English name is missing', () => {
    expect(pickLocalized('en', null, 'গণিত')).toBe('গণিত')
  })

  it('falls back to English in bn locale when the Bangla name is missing', () => {
    expect(pickLocalized('bn', 'Mathematics', null)).toBe('Mathematics')
  })

  it('returns an empty string when both are missing', () => {
    expect(pickLocalized('en', null, undefined)).toBe('')
  })
})
