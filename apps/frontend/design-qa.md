# Tsada Casino game page

## Visual comparison

The two user-supplied PNGs are each 1179 × 2556 px. At 3× they represent a 393 × 852 CSS px phone screen. The comparison pages display the references at 393 px wide, excluding 59 CSS px of status bar and the bottom browser controls. Implementation screenshots were captured in the in-app browser at 1×. The following notes describe the local previews at the time of the review.

- Guest comparison uses the supplied screenshot and the local game. Choose Demo in the center. The first 798 × 706 px capture includes the reference and the implementation side by side. Both frames have 12 px side insets, rounded corners and two groups of bottom actions. The Tsada player spans y=68–634 px. The example spans roughly y=72–614 px. The added height, emerald branding and different game artwork are intentional.
- Signed-in comparison uses the supplied screenshot. Choose Play with test funds in the center. In the 798 × 740 px comparison the old frame is approximately 359 × 508 CSS px. The new frame is 369 × 604 CSS px. The focused header comparison shows the mode and currency replacing the second balance. The former 61 px action row has been removed. The three left controls fit in the mobile bar. The scripted local game starts on a different board from the win in the supplied image. It uses synthetic funds.
- The desktop preview at 1280 × 720 has a 1256 × 640 player. The desktop controls live in the header. There is no mobile navigation occupying the stage.

## Iterations

1. At 320 × 568 and 393 × 706 the guest could launch, expand and restore with the in-game help panel still open. Close returned to the launch controls and Lobby opened the home screen. At 360 px high in landscape the original stacked details placed launch below the navigation (P1). The revised two-column landscape preview showed both actions ending at y=257 px, above navigation at y=300. The player expands automatically with a 44 px toolbar, leaving 316 px of play height. The test frame is capped at 740 px wide and shrank to approximately 643 px in the comparison.
2. With the synthetic profile at 320 × 568, the longer test-funds button pushed Demo behind navigation and the name truncated (P2). Reduced narrow-screen padding and brand type size. In the final 320 × 568 capture both actions occupy y=429–477 px, clear of the bar at y=508. The full brand fits. Rechecked both 393 px comparisons after the change.

## Scope

Checked guest and test-funds launches, game help through resize, restore, close, lobby, wallet visibility, missing game, a long title and a multiple-currency control. No console errors on the inspected game views. Type checking, 11 frontend tests, production build and static generation passed. Live settlement, native iOS Safari and other providers were outside this local UI run. No open P0, P1 or P2 findings.

**Result** — Passed.
