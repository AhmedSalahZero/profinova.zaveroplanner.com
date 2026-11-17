// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: putting saved series back on a page
//  Location: tests/js/utils/restoreSeries.test.js
//
//  A saved row is never thrown away because the study's length changed:
//  saved values that fit are kept, new months take the last saved rate (or
//  0 for amounts), a saved 0 stays 0, and old yearly totals are spread
//  over their months.
// ════════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest'
import { restoreSeries, restoreMonthlyAmounts, toNumber } from '../../../resources/js/Utils/restoreSeries.js'

describe('restoring a saved series', () => {
  it('keeps every saved value when the length is the same', () => {
    expect(restoreSeries([1, '2', 3], 3, 9)).toEqual([1, 2, 3])
  })

  it('fills the months the study gained with the last saved rate', () => {
    expect(restoreSeries([27.25, 26.25], 5, 22)).toEqual([27.25, 26.25, 26.25, 26.25, 26.25])
  })

  it('fills new months with the default for amounts', () => {
    expect(restoreSeries([100, 200], 4, 0, { extend: 'default' })).toEqual([100, 200, 0, 0])
  })

  it('keeps the first months when the study got shorter', () => {
    expect(restoreSeries([1, 2, 3, 4], 2, 0)).toEqual([1, 2])
  })

  it('keeps a saved 0 (it used to become the default)', () => {
    expect(restoreSeries([0, 0], 2, 20)).toEqual([0, 0])
  })

  it('uses the default only when nothing was saved', () => {
    expect(restoreSeries(undefined, 3, 22)).toEqual([22, 22, 22])
    expect(restoreSeries(null, 2, 2.75)).toEqual([2.75, 2.75])
    expect(restoreSeries([], 2, 16)).toEqual([16, 16])
  })

  it('reads {index: value} objects', () => {
    expect(restoreSeries({ 0: '5', 2: 7 }, 4, 1)).toEqual([5, 5, 7, 7])
  })

  it('keeps text values with a text parser', () => {
    expect(restoreSeries(['cash', 'shares'], 3, 'cash', { parse: (v) => v })).toEqual(['cash', 'shares', 'shares'])
  })

  it('reads formatted numbers and turns anything else into the default', () => {
    expect(toNumber('1,250.5')).toBe(1250.5)
    expect(toNumber('abc', 3)).toBe(3)
    expect(toNumber('', 3)).toBe(3)
  })
})

describe('restoring monthly amounts', () => {
  it('spreads old yearly totals over their twelve months', () => {
    const monthly = restoreMonthlyAmounts([1200, 2400], 36)
    expect(monthly).toHaveLength(36)
    expect(monthly[0]).toBe(100)
    expect(monthly[12]).toBe(200)
    expect(monthly[24]).toBe(0)
  })

  it('reads a monthly list as months even when the study got longer (it used to be read as yearly totals)', () => {
    const saved = Array.from({ length: 36 }, () => 1000)
    const monthly = restoreMonthlyAmounts(saved, 60)
    expect(monthly.slice(0, 36)).toEqual(saved)
    expect(monthly[36]).toBe(0)
  })
})
