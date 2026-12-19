# Bonus policy modes

A bonus type such as `deposit`, `no_deposit`, `cashback` or `free_spins` describes the promotion. Its policy fields describe how a stake is funded, where winnings go, whether the promotional principal can convert to cash and what happens when wagering completes.

## Stake source (`wallet_mode`)

| Mode | Effect | Example after a EUR 2 stake, starting with EUR 20 cash and EUR 10 bonus |
| --- | --- | --- |
| `bonus_first` | Use available bonus funds first. Common for welcome and no-deposit offers. | EUR 20 cash, EUR 8 bonus |
| `cash_first` | Use cash first. Bonus funds apply when cash is exhausted or a product rule specifically allows them. Common for deposit promotions that preserve ordinary cash play. | EUR 18 cash, EUR 10 bonus |

## Promotional principal (`bonus_mode`)

- `sticky` makes the principal playable credit. A EUR 10 no-deposit award can fund bets. Completing wagering can release qualifying winnings while leaving the original award non-withdrawable.
- `consumable` treats the award as spendable promotional balance. A player may stake a EUR 10 award and convert the remaining balance at completion if the completion policy allows it. Other completion policies can forfeit the remainder.

## Winnings destination (`win_mode`)

| Mode | Effect of a EUR 7 win on a EUR 2 bonus stake |
| --- | --- |
| `lock_to_bonus` | Add EUR 7 to locked winnings. Available cash stays the same. This is typical for wagering bonuses. |
| `credit_cash` | Add EUR 7 directly to available cash without using the locked balance. This special promotion design increases bonus exposure and generally needs tighter limits. |

## Settlement (`completion_mode`)

| Mode | Before completion | Result |
| --- | --- | --- |
| `release_locked_winnings` | EUR 35 locked, EUR 0 bonus principal | Add EUR 35 to cash and clear locked winnings. This mode releases winnings alone and is useful if principal is exhausted or managed separately. |
| `release_locked_winnings_and_forfeit_bonus_remainder` | EUR 35 locked, EUR 4 bonus principal | Add EUR 35 to cash, clear locked winnings and forfeit the EUR 4 remainder. This is a common welcome offer policy. |
| `release_bonus_and_winnings` | EUR 35 locked, EUR 4 bonus principal | Add EUR 39 to cash and clear both bonus balances. This is the most generous of these settlement choices. |

## Policy examples by promotion

**No-deposit welcome offer.** A typical policy uses bonus funds first, treats the principal as sticky, locks winnings and forfeits remaining principal at completion. If a player receives EUR 10 and finishes wagering with EUR 3 available bonus and EUR 42 locked winnings, EUR 42 becomes available cash and EUR 3 expires.

**Deposit offer.** Two example configurations use `cash_first`, `consumable` and `lock_to_bonus`. The more conservative model uses `release_locked_winnings`. The more generous model uses `release_bonus_and_winnings`.

**Cashback.** Usually calculate cashback over a period and award it as a separate credit. A bonus policy can apply after the credit is posted. Cashback alone need not determine which wallet funds a bet.

**Free spins.** Free spins can use their own stake mechanics. Winnings can still use `lock_to_bonus` with release conditions specific to the promotion.

## Worked example

```json
{
  "type": "no_deposit",
  "wallet_mode": "bonus_first",
  "bonus_mode": "sticky",
  "win_mode": "lock_to_bonus",
  "completion_mode": "release_locked_winnings_and_forfeit_bonus_remainder"
}
```

1. A player registers and receives EUR 10, starting with `real_available = 0` and `bonus_available = 10`.
2. A EUR 2 stake draws on `bonus_available`. A subsequent EUR 8 win goes to `bonus_locked`.
3. After the player completes wagering, qualifying locked winnings move to available cash and remaining promotional principal expires.

The same bonus type can use different policies. Review combinations such as `bonus_first` with `credit_cash`, or `consumable` with `release_bonus_and_winnings`, carefully because they can increase the amount of a promotion that becomes withdrawable. The welcome configuration above limits settlement to qualifying winnings.
