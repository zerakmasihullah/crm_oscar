<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your verification code</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            background: #ffffff;
            font-family: Arial, Helvetica, sans-serif;
            color: #222222;
            -webkit-text-size-adjust: 100%;
        }
        .wrap {
            max-width: 560px;
            margin: 0 auto;
        }
        .pad {
            padding: 28px 24px 16px;
        }
        .logo {
            display: inline-block;
            background: #FF6B00;
            color: #ffffff;
            font-weight: 700;
            font-size: 15px;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            padding: 10px 16px;
            border-radius: 8px;
            text-decoration: none;
        }
        .title {
            margin: 36px 0 10px;
            text-align: center;
            font-size: 28px;
            line-height: 1.25;
            font-weight: 700;
            color: #1a1a1a;
        }
        .subtitle {
            margin: 0 0 22px;
            text-align: center;
            font-size: 16px;
            color: #333333;
        }
        .code-box {
            margin: 0 auto 18px;
            max-width: 280px;
            border: 3px dashed #111111;
            border-radius: 10px;
            padding: 18px 12px;
            text-align: center;
        }
        .code {
            font-size: 34px;
            line-height: 1.1;
            font-weight: 700;
            letter-spacing: 4px;
            font-family: 'Courier New', Courier, monospace;
            color: #111111;
        }
        .meta {
            margin: 0 0 8px;
            text-align: center;
            font-size: 15px;
            color: #333333;
        }
        .footer {
            background: #f2f2f2;
            padding: 22px 24px 28px;
            text-align: center;
            color: #555555;
            font-size: 13px;
            line-height: 1.55;
        }
        .footer a {
            color: #0B5FFF;
            text-decoration: underline;
        }
        .company {
            margin-top: 14px;
            font-size: 12px;
            color: #666666;
        }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="pad">
            <div>
                <span class="logo">{{ $brandName }}</span>
            </div>

            <h1 class="title">Your verification code</h1>
            <p class="subtitle">Enter this code to log in:</p>

            <div class="code-box">
                <div class="code">{{ $code }}</div>
            </div>

            <p class="meta">It's valid for 10 minutes.</p>
            <p class="meta">Don't share this code with anyone.</p>
        </div>

        <div class="footer">
            <div><a href="https://{{ $siteHost }}">{{ $siteHost }}</a></div>
            <p style="margin: 14px 0 0;">
                {{ $brandName }} will never, ever email you asking for your bank or card details.
                So, if you do receive something like this, delete it. We advise changing your password regularly too.
            </p>
            <div class="company">{{ $companyLine }}</div>
        </div>
    </div>
</body>
</html>
