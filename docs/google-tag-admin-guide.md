# Google Tag Admin Guide

Google Tag is used to connect Google Analytics, Google Ads, and other Google marketing tools to the public casino website. The casino admin panel stores only the public Tag ID. When the provider is enabled, the player loads the Google Tag script after country access is allowed and the site or lobby bootstrap returns a Tag ID. The OAuth callback skips tracking.

## Where To Configure It

1. Open the casino admin panel.
2. Go to **Providers**.
3. Find the **Google Tag** provider.
4. Open the provider details page.

If **Google Tag** is not listed, ask the technical team to run the seeders or check the latest deployment.

## What To Enter

Enter the Google Tag identifier in the **Tag ID** field.

Valid examples:

```text
G-XXXXXXXXXX
AW-XXXXXXXXXX
DC-XXXXXXXXXX
```

You can usually find the Tag ID in Google Analytics or Google Ads:

- Google Analytics: **Admin** -> **Data streams** -> select the web stream -> **Measurement ID**
- Google Ads: **Tools** -> **Data Manager** / **Google tag** -> Tag ID

Do not paste the full Google Tag HTML snippet. The admin panel expects only the identifier.

## How To Enable Google Tag

1. Open the **Google Tag** provider.
2. Fill in the **Tag ID** field.
3. Enable **Provider enabled**.
4. Click **Save provider**.
5. Wait up to 1 minute. The public bootstrap endpoint is cached for 60 seconds.

After that, the frontend will inject the Google Tag script into public website pages.

## How To Disable Google Tag

1. Open the **Google Tag** provider.
2. Disable **Provider enabled**.
3. Click **Save provider**.
4. Wait up to 1 minute for the cache to refresh.

The Tag ID can remain saved. While the provider is disabled, the frontend will not inject the Google Tag script.

## How To Verify It Works

### Quick Browser Check

1. Open the public casino website.
2. Open browser developer tools.
3. Go to the **Network** tab.
4. Reload the page.
5. Search for a request to:

```text
https://www.googletagmanager.com/gtag/js?id=<Tag ID>
```

If the request is present, the tag has been added to the page.

### Google Tools Check

You can also verify the setup with:

- Google Tag Assistant
- Google Analytics realtime reports
- Google Ads diagnostics

If Google Tag Assistant does not detect the tag immediately after saving, wait 1 minute and reload the page with the browser cache disabled.

## Important Limitations

- The admin panel stores only the public Tag ID, not a secret key.
- One active **Google Tag** provider controls one Tag ID.
- Changes are not instant because the public bootstrap API is cached for 60 seconds.
- If the Tag ID is incorrect, the frontend may still inject the script, but Google will not receive events correctly.
- Full custom HTML snippets and additional scripts are not supported through this field.

## When To Contact The Technical Team

Contact the technical team if:

- **Google Tag** is missing from the **Providers** section;
- the tag request is missing from the Network tab after a minute and a reload;
- Google Tag Assistant reports an installation error;
- multiple independent Google tags need to be connected at the same time;
- consent mode, enhanced conversions, or custom ecommerce events need to be configured.
