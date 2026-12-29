# Outlook CRM Integration Guide

## Overview

This API lets your CRM read and send email and manage calendar events through the Outlook account connected to the forwarding app.

Your CRM authenticates with an API key generated in the configuration screen. The forwarding app handles the Outlook connection. Your CRM does not need its own Microsoft OAuth implementation.

The current integration uses **one shared Outlook mailbox**. Every valid API key has access to the same mailbox and the same allowed operations; keys do not have individual permissions or read-only scopes.

## 1. Prepare the forwarding app

1. Sign in to the configuration screen.
2. Connect the Outlook account you want the CRM to use.
3. Generate a named API key, such as `CRM Production`.
4. Copy the key immediately: it is shown only once.
5. Obtain the appropriate API base URL from the configuration screen. Use its test address during development and its live address only after publishing.
6. Before publishing, replace the temporary admin password with a strong password and turn email confirmation back on.

At the time this guide was prepared, the app had no published URL. The earlier verification did not exercise real Outlook mail delivery; confirm the connection before relying on it.

## 2. Configure your CRM

Store these settings in your CRM server's secret configuration:

```text
OUTLOOK_FORWARDER_BASE_URL=<API base URL ending in /api/public/outlook>
OUTLOOK_FORWARDER_API_KEY=<key generated in the configuration screen>
```

The angle-bracket values above are placeholders, not credentials or working URLs. Do not include a trailing slash in the base URL.

Keep the API key on your CRM server. Do not put it in frontend code, browser storage, a public repository, a query string, or application logs.

### Request URL

Append the Outlook path to the API base URL:

```text
{OUTLOOK_FORWARDER_BASE_URL}/me/messages
```

Do not append another `/v1.0` or `/api/public/outlook`. The forwarding app already supplies the Microsoft Graph v1.0 connection.

### Authentication

Preferred header:

```http
Authorization: Bearer YOUR_API_KEY
```

Alternative:

```http
x-api-key: YOUR_API_KEY
```

If both are present, the Bearer key takes precedence. Admin sign-in credentials are not used for CRM API calls.

For JSON requests, also send:

```http
Content-Type: application/json
```

## 3. Test a read request first

Run this from the CRM server or a terminal where the environment variables are already set:

```bash
curl --get "${OUTLOOK_FORWARDER_BASE_URL}/me/messages" \
  --header "Authorization: Bearer ${OUTLOOK_FORWARDER_API_KEY}" \
  --data-urlencode '$top=10' \
  --data-urlencode '$orderby=receivedDateTime desc'
```

A successful list request returns Outlook's JSON response, typically containing a `value` array. An empty array can be a valid result.

Check the request log in the configuration screen to confirm the key, path, status and outcome. Start with reads before testing operations that send mail or modify events.

## 4. Send an email

Only run this example after replacing the sample recipient with an address you intend to email. This operation sends real mail through the connected account.

```bash
curl --request POST "${OUTLOOK_FORWARDER_BASE_URL}/me/sendMail" \
  --header "Authorization: Bearer ${OUTLOOK_FORWARDER_API_KEY}" \
  --header 'Content-Type: application/json' \
  --data '{
    "message": {
      "subject": "CRM notification",
      "body": {
        "contentType": "Text",
        "content": "Your appointment has been confirmed."
      },
      "toRecipients": [
        {
          "emailAddress": {
            "address": "recipient@example.com"
          }
        }
      ]
    }
  }'
```

Use `contentType: "HTML"` for an HTML email body. A successful send may return an empty response body; do not require JSON to treat it as successful. Outlook accepting a send request is not proof that the recipient received it.

## 5. Reply to a message

Replace `MESSAGE_ID` with the message ID returned by Outlook. Encode dynamic IDs as URL path segments when constructing requests in your CRM.

```http
POST {OUTLOOK_FORWARDER_BASE_URL}/me/messages/MESSAGE_ID/reply
Authorization: Bearer YOUR_API_KEY
Content-Type: application/json
```

```json
{
  "comment": "Thanks, your request has been received."
}
```

## 6. Create a calendar event

This request creates a real event in the connected account. Choose the correct date and time zone for your business.

```http
POST {OUTLOOK_FORWARDER_BASE_URL}/me/events
Authorization: Bearer YOUR_API_KEY
Content-Type: application/json
```

```json
{
  "subject": "Client call",
  "start": {
    "dateTime": "2027-01-12T10:00:00",
    "timeZone": "Asia/Manila"
  },
  "end": {
    "dateTime": "2027-01-12T10:30:00",
    "timeZone": "Asia/Manila"
  }
}
```

Always set `timeZone` on both `start` and `end`. The date, time zone, subject and email text in this guide are illustrative, not configured business values.

## 7. Endpoint reference

All paths below are appended to `OUTLOOK_FORWARDER_BASE_URL`. Replace braces with actual IDs; do not send the braces literally.

| Operation | Method | Path |
| --- | --- | --- |
| List messages | GET | `/me/messages` |
| Read message | GET | `/me/messages/{messageId}` |
| Send email | POST | `/me/sendMail` |
| Reply | POST | `/me/messages/{messageId}/reply` |
| Forward email | POST | `/me/messages/{messageId}/forward` |
| Move message | POST | `/me/messages/{messageId}/move` |
| Delete message | DELETE | `/me/messages/{messageId}` |
| Create draft | POST | `/me/messages` |
| Update draft | PATCH | `/me/messages/{draftId}` |
| Send draft | POST | `/me/messages/{draftId}/send` |
| List folders | GET | `/me/mailFolders` |
| List folder messages | GET | `/me/mailFolders/{folderId}/messages` |
| List attachments | GET | `/me/messages/{messageId}/attachments` |
| Read attachment | GET | `/me/messages/{messageId}/attachments/{attachmentId}` |
| Add attachment | POST | `/me/messages/{messageId}/attachments` |
| List events | GET | `/me/events` |
| Create event | POST | `/me/events` |
| Update event | PATCH | `/me/events/{eventId}` |
| Delete event | DELETE | `/me/events/{eventId}` |
| Events in a date range | GET | `/me/calendarView` |
| Check availability | POST | `/me/calendar/getSchedule` |

Request bodies and query parameters follow Microsoft Graph v1.0. The forwarding app does not translate CRM-specific field names into Outlook fields. Consult Microsoft's Graph v1.0 documentation for operation-specific required fields and account permissions.

The route accepts `GET`, `POST`, `PATCH`, `PUT` and `DELETE`; Outlook decides which methods are valid for each operation.

Only these resource roots and their descendants are forwarded:

```text
/me/messages
/me/sendMail
/me/mailFolders
/me/events
/me/calendarView
/me/calendar
```

Other resources, such as `/users/...` and `/me/drive/...`, are blocked.

## 8. Query parameters, headers and pagination

Query parameters are passed through unchanged. Common options include:

```text
$top, $skip, $select, $filter, $orderby, $search, $count
```

URL-encode query values using your HTTP client's query builder. Not every option is valid for every Outlook operation.

The forwarding app forwards these caller headers:

```text
Content-Type
Prefer
ConsistencyLevel
Accept
```

It substitutes its own connected credentials for Outlook authentication. Your CRM API key is not sent to Microsoft.

### Pagination

Outlook pagination links, such as `@odata.nextLink`, are returned unchanged. They may point to Microsoft directly rather than to the forwarding app.

For a subsequent page:

1. Parse the returned link as a URL.
2. Verify that it identifies the expected Microsoft Graph service and a permitted `/v1.0/me/...` resource.
3. Remove only the leading `/v1.0` from its path.
4. Append the remaining `/me/...` path and its complete query string to your forwarding API base URL.
5. Send the request with your CRM API key.

Preserve opaque pagination query values exactly. Never send your CRM API key to the original Microsoft URL or to an arbitrary host from a returned link.

## 9. Handle responses safely

The forwarding API returns Outlook's status code and response body without a custom wrapper. It forwards the response content type and sets `Cache-Control: no-store`.

Your CRM should:

- Check the HTTP status before treating a response as successful.
- Read the response body only if one exists; successful operations can have empty bodies.
- Parse JSON only when appropriate; do not assume every response is JSON.
- Store Outlook IDs from successful responses when you need to update, reply to or delete a resource later.
- Show an actionable error without exposing API keys or mail contents in logs.

The current forwarding implementation does not preserve arbitrary Outlook response headers, including `Retry-After`. Do not rely on that header reaching your CRM.

## 10. Errors and troubleshooting

Errors generated by the forwarding app have this shape:

```json
{
  "error": "invalid_key",
  "message": "This API key is not recognized."
}
```

Outlook errors are returned as received and can have a different shape.

| HTTP status | App error or log outcome | Action |
| --- | --- | --- |
| 401 | `missing_key` | Add the Bearer header or `x-api-key`. |
| 401 | `invalid_key` | Check that the entire generated key was copied correctly. |
| 401 | `revoked_key` | Generate a replacement key and update the CRM. |
| 404 | `path_not_allowed` | Check the path and allowed resource roots. |
| 503 | `outlook_not_connected` | Connect Outlook and confirm connection credentials are available. |
| 502 | `outlook_unreachable` | Check connectivity; consider retrying a safe read. |
| 500 | `internal_error` | Inspect server diagnostics; this failure may not have a request-log row. |
| Outlook error status | `outlook_error` in logs | Inspect the returned Outlook error for permission, payload or account issues. |

The forwarding app does not automatically retry requests. Do not blindly retry sending email or creating events after a timeout: the original action may have completed, and a retry could duplicate it. Make retry policy and duplicate prevention explicit in your CRM.

## 11. Diagnose requests in the configuration screen

1. Select the API key used by your CRM.
2. Enable **Only failed requests** when investigating an error.
3. Open a request row.
4. Inspect its method, path, query string, status, duration and outcome.
5. Read the diagnostic detail, if available.

The screen displays the latest **up to 200 matching requests**. This is a display limit, not a retention guarantee.

Stored diagnostic limits:

| Field | Limit |
| --- | --- |
| Path | 300 characters |
| Query string | 500 characters |
| Outlook error detail | 4,000 characters |

Request bodies and successful response bodies are not stored. Query strings and provider error details are stored, so avoid putting secrets or unnecessary sensitive information in them. Logs are not full message archives.

## 12. Rotate an API key

1. Generate a new key in the configuration screen.
2. Update the CRM server's secret configuration.
3. Make a read request with the new key and verify its log entry.
4. Revoke the old key.
5. Confirm no CRM process is still using the old key.

Only hashes are stored, so an existing full key cannot be recovered from the configuration screen. Generate a replacement if it is lost.

## 13. Current boundaries

- One shared connected Outlook mailbox.
- No per-key operation scopes or read-only keys.
- No automatic request retries or pagination-link rewriting.
- No `OPTIONS` handler or cross-origin browser access setup; integrate from your CRM server.
- No guarantee that every internal failure is recorded: key lookup failures can return before a log is saved, and log writes themselves can fail.
- Real Outlook operation success depends on the connected account and its granted permissions.

## Integration checklist

- [ ] Outlook account connected and verified with a read request.
- [ ] Correct test or published API base URL configured.
- [ ] API key stored only on the CRM server.
- [ ] Read request succeeds and appears under the expected key in logs.
- [ ] Required email and calendar operations tested deliberately.
- [ ] Empty responses and Outlook error bodies handled correctly.
- [ ] Pagination routed back through the forwarding API.
- [ ] Safe retry and duplicate-prevention policy defined.
- [ ] Key rotation procedure documented.
- [ ] Temporary admin credentials hardened and email confirmation re-enabled before publishing.
