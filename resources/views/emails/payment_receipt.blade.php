<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Payment Receipt</title>
</head>
<body style="font-family: Arial, sans-serif; background-color: #f6f9fc; margin: 0; padding: 0;">

    <table align="center" width="600" cellpadding="0" cellspacing="0" style="background: #ffffff; margin: 30px auto; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); overflow: hidden;">
        <!-- Logo -->
        <tr>
            <td style="text-align: center; padding: 20px; background: #ffffff;">
                <img src="{{ asset('images/logo.png') }}" alt="{{ config('app.name') }} Logo" width="120" style="max-width: 100%; height: auto;">
            </td>
        </tr>

        <!-- Header -->
        <tr>
            <td style="background: #2b7cff; color: #ffffff; text-align: center; padding: 20px;">
                <h1 style="margin: 0; font-size: 22px;">Payment Receipt</h1>
            </td>
        </tr>

        <!-- Body -->
        <tr>
            <td style="padding: 30px; color: #333333; font-size: 15px; line-height: 1.6;">
                <p style="margin-bottom: 15px;">Hello <strong>{{ $customerName }}</strong>,</p>

                <p style="margin-bottom: 25px;">We have received your payment. Below are the details of your transaction:</p>

                <table width="100%" cellpadding="8" cellspacing="0" style="border-collapse: collapse; margin-bottom: 25px;">
                    <tr style="background: #f1f5f9;">
                        <td style="font-weight: bold; width: 40%;">Name:</td>
                        <td>{{ $customerName }}</td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold;">Email:</td>
                        <td>{{ $customerEmail }}</td>
                    </tr>
                    <tr style="background: #f1f5f9;">
                        <td style="font-weight: bold;">Amount Paid:</td>
                        <td>KES {{ number_format($amount, 2) }}</td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold;">Receipt Number:</td>
                        <td>{{ $receipt ?? 'Pending' }}</td>
                    </tr>
                    <tr style="background: #f1f5f9;">
                        <td style="font-weight: bold;">Status:</td>
                        <td>{{ ucfirst($status) }}</td>
                    </tr>
                </table>

                <p style="margin-bottom: 10px;">Thank you for your payment!</p>
                <p style="margin: 0;">Regards,<br><strong>{{ config('app.name') }} Team</strong></p>
            </td>
        </tr>

        <!-- Footer -->
        <tr>
            <td style="background: #f8fafc; text-align: center; padding: 15px; font-size: 12px; color: #777777;">
                &copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.
            </td>
        </tr>
    </table>

</body>
</html>

