<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>New service quote request</title>
</head>
<body style="margin:0; padding:32px 16px; background-color:#f3f4f6; color:#1f2937; font-family:Arial, Helvetica, sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px; margin:0 auto; background:#ffffff; border-radius:12px; overflow:hidden;">
        <tr>
            <td style="padding:28px 32px; background:#180F28; color:#ffffff;">
                <p style="margin:0 0 8px; color:#C084FC; font-size:12px; font-weight:bold; letter-spacing:1.5px; text-transform:uppercase;">Service inquiry</p>
                <h1 style="margin:0; font-size:24px; line-height:1.3;">New quote request</h1>
            </td>
        </tr>
        <tr>
            <td style="padding:28px 32px;">
                <p style="margin:0 0 6px; color:#6b7280; font-size:12px; font-weight:bold; text-transform:uppercase;">Name</p>
                <p style="margin:0 0 18px; font-size:16px;">{{ $quoteRequest->name }}</p>

                <p style="margin:0 0 6px; color:#6b7280; font-size:12px; font-weight:bold; text-transform:uppercase;">Email</p>
                <p style="margin:0 0 18px; font-size:16px;"><a href="mailto:{{ $quoteRequest->email }}" style="color:#6D28D9; text-decoration:none;">{{ $quoteRequest->email }}</a></p>

                <p style="margin:0 0 6px; color:#6b7280; font-size:12px; font-weight:bold; text-transform:uppercase;">Service</p>
                <p style="margin:0 0 18px; font-size:16px;">{{ $quoteRequest->service }}</p>

                @if ($quoteRequest->budget)
                    <p style="margin:0 0 6px; color:#6b7280; font-size:12px; font-weight:bold; text-transform:uppercase;">Budget</p>
                    <p style="margin:0 0 18px; font-size:16px;">{{ $quoteRequest->budget }}</p>
                @endif

                @if ($quoteRequest->payoneer_email)
                    <p style="margin:0 0 6px; color:#6b7280; font-size:12px; font-weight:bold; text-transform:uppercase;">Payoneer email</p>
                    <p style="margin:0 0 18px; font-size:16px;">{{ $quoteRequest->payoneer_email }}</p>
                @endif

                <div style="padding:20px; background:#f9fafb; border-left:4px solid #8B5CF6; border-radius:4px;">
                    <p style="margin:0 0 10px; color:#6b7280; font-size:12px; font-weight:bold; text-transform:uppercase;">Project details</p>
                    <div style="font-size:15px; line-height:1.7; overflow-wrap:anywhere;">{!! nl2br(e($quoteRequest->details)) !!}</div>
                </div>

                <p style="margin:24px 0 0; color:#6b7280; font-size:13px; line-height:1.5;">Reply to this email to contact {{ $quoteRequest->name }}.</p>
            </td>
        </tr>
    </table>
</body>
</html>
