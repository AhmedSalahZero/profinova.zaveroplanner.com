// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — gross salary from the net salary
//  Location: resources/js/Utils/salaryGrossUp.js
//
//  The employee receives the net; the salary tax and the social insurance are deducted from the gross:
//    gross = net ÷ (1 − tax − social insurance).
//  Net 10,000, tax 20%, social insurance 10% → gross 14,285.71 (tax 2,857.14, social insurance 1,428.57).
//  The same rule as the server (app/Support/SalaryGrossUp.php).
// ══════════════════════════════════════════════════════════════════

/**
 * @param {number} net                 net salary
 * @param {number} taxPct              salary tax in percent (20 = 20%)
 * @param {number} socialInsurancePct  social insurance in percent
 * @returns {number} the gross salary; 0 when tax + social insurance reach 100% (the server refuses those rates)
 */
export function grossSalary(net, taxPct, socialInsurancePct) {
  const remaining = 1 - (Number(taxPct) || 0) / 100 - (Number(socialInsurancePct) || 0) / 100
  if (remaining <= 0) return 0
  return (Number(net) || 0) / remaining
}
