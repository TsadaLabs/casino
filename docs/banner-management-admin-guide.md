# Banner Management System for Administrators

## Overview

The banner system allows administrators to manage promotional and informational banners from the admin panel. Banners are stored in the database and are no longer hardcoded in the frontend.

A banner appears on the website only when it is created, active, attached to an active placement, and passes all display rules such as schedule, audience, and placement limits.

## Core Concepts

### Banner

A Banner is the actual promotional content. It contains the image, text, call-to-action, link behavior, status, audience, and schedule.

Main fields:

| Field | Purpose |
| --- | --- |
| `Title` | Main banner title. Used in admin previews, accessibility, and frontend text if needed. |
| `Subtitle` | Optional supporting text. |
| `CTA Label` | Optional button or action text. |
| `Image URL` | The image displayed in the banner carousel. |
| `Link Type` | Defines what happens when a user clicks the banner. |
| `Link Target` | The destination for internal, external, game, or category links. |
| `Bonus` | A selected bonus when `Link Type = bonus`. |
| `Status` | Controls whether the banner can be shown: `draft`, `active`, or `inactive`. |
| `Audience` | Defines who can see the banner: all users, guests, or authenticated players. |
| `Starts At` | Optional start date and time. |
| `Ends At` | Optional end date and time. |
| `Metadata` | Optional JSON for non-critical extra information. |

### Banner Placement

A Banner Placement is a location on the website where banners can appear.

Example:

```text
home_carousel
```

This placement is used by the homepage carousel.

Main fields:

| Field | Purpose |
| --- | --- |
| `Key` | Technical identifier, for example `home_carousel`. |
| `Label` | Human-readable admin label. |
| `Active` | Enables or disables the entire placement. |
| `Include in Bootstrap` | Allows banners from this placement to be included in the frontend bootstrap response. |
| `Max Items` | Limits how many banners can be returned for this placement. |

### Banner Placement Item

A Banner Placement Item is the connection between a banner and a placement.

This is important because one banner can appear in multiple placements, and each placement can have its own order and schedule for that banner.

Main fields:

| Field | Purpose |
| --- | --- |
| `Sort Order` | Controls the banner position inside that placement. Lower numbers appear first. |
| `Active` | Enables or disables the banner only in this placement. |
| `Starts At` | Optional placement-specific start date and time. |
| `Ends At` | Optional placement-specific end date and time. |

## How Banners Reach the Website

The display chain works like this:

1. An admin creates a banner.
2. An admin creates or selects a placement.
3. The banner is attached to the placement.
4. If the placement has `Include in Bootstrap` enabled, its banners are returned in `/api/public/bootstrap`.
5. The homepage carousel reads banners from `home_carousel`.
6. If no banners are returned, the carousel is not shown.

## Display Rules

A banner is shown only when all of these conditions are true:

- The placement is active.
- The banner is active.
- The banner-placement connection is active.
- The banner is within its `Starts At` and `Ends At` schedule.
- The placement item is within its own `Starts At` and `Ends At` schedule.
- The banner audience matches the current user type.
- The banner is not excluded by the placement `Max Items` limit.
- The banner is ordered by `Sort Order`.

Examples:

- Banner is active, but placement is inactive: the banner is not shown.
- Placement is active, but the placement item is inactive: the banner is not shown.
- Banner starts tomorrow: it is not shown today.
- Audience is `guests`: logged-in players do not see it.

## Audience Rules

| Audience | Meaning | Example |
| --- | --- | --- |
| `all` | Visible to everyone. | General announcement. |
| `guests` | Visible only to visitors who are not logged in. | Registration or welcome offer. |
| `authenticated` | Visible only to logged-in players. | Deposit reload or cashback offer. |

Choose the audience carefully. A registration banner should usually target `guests`, while a deposit campaign should usually target `authenticated`.

## Link Types

| Link Type | Behavior |
| --- | --- |
| `none` | Banner is not clickable. |
| `internal` | Opens an internal page, such as `/promotions`. |
| `external` | Opens an external URL. |
| `bonus` | Links the banner to a selected bonus. |
| `game` | Opens a game page by slug. |
| `category` | Opens a category page by slug. |

Rules:

- `internal`, `external`, `game`, and `category` require `Link Target`.
- `bonus` requires selecting a `Bonus`.
- `none` does not need `Link Target`.

## Bootstrap

The lobby requests `/api/public/bootstrap?scope=lobby` for the home carousel. Opening a game directly skips carousel data.

A placement is included in bootstrap only when `Include in Bootstrap` is enabled. The homepage carousel currently reads banners from:

```text
home_carousel
```

If `home_carousel` is not active or not included in bootstrap, the homepage carousel will not receive banners.

## Creating a Homepage Carousel Banner

1. Open `Admin -> Banners`.
2. Check that placement `home_carousel` exists.
3. Make sure `home_carousel` has:
   - `Active` enabled.
   - `Include in Bootstrap` enabled.
   - `Max Items` high enough.
4. Click `Create Banner`.
5. Fill in `Title`, `Subtitle`, and `CTA Label`.
6. Add `Image URL`.
7. Choose `Link Type`.
8. Set `Status` to `active`.
9. Select the correct `Audience`.
10. Set `Starts At` and `Ends At` if the banner should be scheduled.
11. Save the banner.
12. In `Placement Assignment`, attach it to `home_carousel`.
13. Set `Sort Order`.
14. Make sure the placement item is active.
15. Check the homepage.

## Changing Banner Order

Banner order is not stored on the banner itself. It is stored in the banner-placement connection.

This means the same banner can appear first in one placement and later in another placement.

Use `Sort Order` inside the placement assignment:

```text
1 = first
2 = second
3 = third
```

## Temporarily Disabling Banners

There are several ways to hide a banner:

| Action | Result |
| --- | --- |
| Set banner `Status` to `inactive` | Hides the banner everywhere. |
| Disable the placement item | Hides the banner only in that placement. |
| Set `Ends At` | Automatically hides the banner after a specific time. |
| Disable the placement | Hides the entire banner area. |

Use placement item disabling when you only want to remove a banner from one location without affecting other placements.

## Common Scenarios

### Show a Registration Banner Only to New Visitors

- Create or edit the banner.
- Set `Audience = guests`.
- Set `Status = active`.
- Attach it to `home_carousel`.

### Show a Reload Bonus Only to Logged-In Players

- Set `Link Type = bonus`.
- Select the reload bonus.
- Set `Audience = authenticated`.
- Attach it to the required placement.

### Schedule a Weekend Campaign

- Set banner `Starts At` to the campaign start time.
- Set banner `Ends At` to the campaign end time.
- Keep the banner active.
- Confirm the placement item is also active.

### Remove a Banner From Homepage Without Deleting It

- Open the banner.
- Find the `home_carousel` placement assignment.
- Disable or remove that placement item.

### Limit Carousel to Three Banners

- Open the `home_carousel` placement.
- Set `Max Items = 3`.
- Make sure the desired banners have the lowest `Sort Order` values.

## Troubleshooting

If a banner is not visible, check:

- Is the banner status `active`?
- Is the placement active?
- Is the banner attached to the correct placement?
- Is the placement item active?
- Is `Include in Bootstrap` enabled for `home_carousel`?
- Is the current date inside `Starts At` and `Ends At`?
- Is the audience correct for the current user?
- Is the banner hidden by `Max Items`?
- Is `Link Type` configured correctly?
- If `Link Type = bonus`, is a bonus selected?

## Best Practices

- Use clear titles so banners are easy to identify in the admin panel.
- Do not delete banners if they may be reused later; deactivate them instead.
- Use scheduling for campaigns instead of manual switching.
- Keep homepage carousel banners limited and focused.
- Always verify audience before publishing.
- Check image URLs before activating banners.
- Avoid using metadata for important display rules.

## Pre-Publishing Checklist

Before publishing a banner, confirm:

- Banner status is `active`.
- Image URL works.
- Link Type is correct.
- Link Target or Bonus is configured correctly.
- Audience is correct.
- Schedule is correct.
- Banner is attached to the correct placement.
- Placement item is active.
- Placement is active.
- `Include in Bootstrap` is enabled for homepage carousel banners.
- Sort Order is correct.
- Max Items does not hide the banner.
