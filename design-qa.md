# Providers screen review

**Findings**

- Resolved P1. At 390 px the shared 288 px sidebar clipped the title and cards. The mobile section selector now sits above the content below 768 px. The second and final captures show the whole card, including its status and arrow. Changing sections and returning to Providers worked.
- Resolved P2. The first 1280 × 720 capture cut off the Email and Tracking cards at the footer. Reducing vertical spacing on short displays brought all eight cards above the footer. The last row now ends at y = 629 px with the footer starting at 663 px.
- One hydration mismatch appeared during the initial unauthenticated redirect to login. It did not recur on authenticated Providers loads or when following the eight links. This review used an isolated synthetic API and did not verify real sign-in or saving changes.

**Comparison evidence**

The reference screenshot is 3384 × 1912 px at 2×. The reference crop excludes the browser, account header and window edge. The 3372 × 1588 px crop was displayed at 1686 × 794 CSS px alongside the equivalent area of the rendered page in a 1686 × 916 CSS px frame. Both comparison passes used the same eight disabled providers and dark theme. The browser captures in this session were 1280 × 720 px at 1×. The comparison and narrow views were captured locally.

- The full comparison preserves the sidebar alignment, 32 px desktop inset, zinc surfaces, fine borders, 12 px corners and amber selection. The grouped cards intentionally replace the columns, duplicate heading and Refresh action.
- The focused card review showed distinct local marks at 44 px with no clipped edges. Dummy uses a beaker. Google Tag uses the Tag Manager mark. The system sans-serif uses a bold 24 px page heading, semibold 16 px names, 14 px supporting text and 12 px status labels. Payment display names remain visible. Enabled and disabled states use both wording and color.
- At 390 × 844 and 780 × 844 the cards stack. At 390 px the badge moves under the text. An additional provider with an unfamiliar type received a new section and a generic icon.

**Checks completed**

- Built the Nuxt admin app and ran all 12 admin tests in Docker.
- Opened all eight detail routes and returned to the grid. Verified keyboard focus, mixed statuses and the enabled count.
- Verified the empty state, a simulated request failure and successful recovery with Try again.

**Result** — Passed.
