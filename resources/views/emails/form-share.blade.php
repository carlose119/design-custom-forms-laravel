<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $formTitle }}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f4f4f7; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f4f4f7; padding: 40px 0;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                    {{-- Header --}}
                    <tr>
                        <td style="background-color: {{ $brandPrimaryColor }}; padding: 32px; text-align: center;">
                            <h1 style="margin: 0; color: #ffffff; font-size: 24px; font-weight: 700;">
                                {{ $formTitle }}
                            </h1>
                        </td>
                    </tr>

                    {{-- Body --}}
                    <tr>
                        <td style="padding: 32px;">
                            @if(!empty($formDescription))
                                <p style="margin: 0 0 20px 0; color: #374151; font-size: 16px; line-height: 1.6;">
                                    {{ $formDescription }}
                                </p>
                            @endif

                            @if(!empty($creatorMessage))
                                <div style="background-color: #f9fafb; border-left: 4px solid {{ $brandPrimaryColor }}; padding: 16px 20px; margin: 0 0 24px 0; border-radius: 0 4px 4px 0;">
                                    <p style="margin: 0 0 8px 0; font-size: 12px; font-weight: 600; color: #6b7280; text-transform: uppercase; letter-spacing: 0.05em;">
                                        Personal Message
                                    </p>
                                    <p style="margin: 0; color: #374151; font-size: 15px; line-height: 1.5;">
                                        {{ $creatorMessage }}
                                    </p>
                                </div>
                            @endif

                            {{-- CTA Button --}}
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td align="center" style="padding: 8px 0 24px 0;">
                                        <a href="{{ $formUrl }}"
                                           style="display: inline-block; background-color: {{ $brandPrimaryColor }}; color: #ffffff; font-size: 16px; font-weight: 600; text-decoration: none; padding: 14px 40px; border-radius: 6px;">
                                            Open Form
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            {{-- Fallback URL --}}
                            <p style="margin: 0 0 8px 0; color: #9ca3af; font-size: 13px; text-align: center;">
                                Can't click the button? Copy this link:
                            </p>
                            <p style="margin: 0; color: #6b7280; font-size: 13px; text-align: center; word-break: break-all;">
                                {{ $formUrl }}
                            </p>
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td style="padding: 20px 32px; border-top: 1px solid #e5e7eb; text-align: center;">
                            <p style="margin: 0; color: #9ca3af; font-size: 13px;">
                                Sent via {{ config('app.name') }}
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
