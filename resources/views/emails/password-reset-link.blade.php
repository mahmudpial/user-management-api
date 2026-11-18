<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Password reset</title>
</head>
<body style="margin:0; padding:32px 16px; background-color:#f3f4f6; color:#1f2937; font-family:Arial, Helvetica, sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px; margin:0 auto; background:#ffffff; border-radius:12px; overflow:hidden;">
        <tr>
            <td style="padding:28px 32px; background:#180F28; color:#ffffff;">
                <p style="margin:0 0 8px; color:#C084FC; font-size:12px; font-weight:bold; letter-spacing:1.5px; text-transform:uppercase;">Account security</p>
                <h1 style="margin:0; font-size:24px; line-height:1.3;">Reset your password</h1>
            </td>
        </tr>
        <tr>
            <td style="padding:28px 32px;">
                <p style="margin:0 0 16px; font-size:16px;">Hello {{ $user->name }},</p>
                <p style="margin:0 0 24px; color:#4b5563; line-height:1.7;">Use the button below to choose a new password. This link expires in 60 minutes.</p>
                <p style="margin:0 0 24px;">
                    <a href="{{ $resetUrl }}" style="display:inline-block; border-radius:10px; padding:13px 20px; color:#ffffff; background:#6D28D9; font-weight:bold; text-decoration:none;">Reset password</a>
                </p>
                <p style="margin:0; color:#6b7280; font-size:13px; line-height:1.6;">If you did not request a password reset, you can ignore this email.</p>
            </td>
        </tr>
    </table>
</body>
</html>
