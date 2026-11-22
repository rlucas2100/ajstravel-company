param([string]$StripeProfile = 'default')

$ErrorActionPreference = 'Stop'
if ($StripeProfile -notmatch '^[A-Za-z0-9_.-]+$') { throw 'Choose a valid Stripe CLI project name.' }
if ($env:STRIPE_API_KEY -and $env:STRIPE_API_KEY -notmatch '^(sk|rk)_test_') {
    throw 'The Stripe CLI must use a test key.'
}

function Invoke-Stripe([string[]]$Arguments) {
    $ErrorActionPreference = 'Continue'
    $response = & stripe @Arguments --project-name $StripeProfile --color off 2>$null
    if ($LASTEXITCODE -ne 0) { throw 'Stripe request failed. Check your CLI sign-in and test account access.' }
    return ($response | Out-String | ConvertFrom-Json -ErrorAction Stop)
}

function Require-TestObject($Object, [string]$ExpectedType) {
    if ($Object.object -ne $ExpectedType -or $Object.livemode -isnot [bool] -or $Object.livemode) {
        throw "Stripe returned an unexpected $ExpectedType object. Use a test account or sandbox."
    }
}

Push-Location (Split-Path -Parent $PSScriptRoot)
try {
    Require-TestObject (Invoke-Stripe @('get', '/v1/balance')) 'balance'
    $account = Invoke-Stripe @('get', '/v1/account')
    if ($account.object -ne 'account' -or $account.id -notmatch '^acct_[A-Za-z0-9]+$') {
        throw 'The selected Stripe account could not be verified.'
    }

    $catalogue = node --input-type=module -e "import { demoOffers } from './lib/packages.mjs'; console.log(JSON.stringify(demoOffers));"
    if ($LASTEXITCODE -ne 0) { throw 'The package catalogue could not be loaded.' }
    $offers = $catalogue | ConvertFrom-Json
    $dataFolder = New-Item -ItemType Directory -Path 'data' -Force
    $destination = Join-Path $dataFolder.FullName 'stripe-test-links.json'
    $links = [ordered]@{ stripeAccountId = $account.id }
    if (Test-Path -LiteralPath $destination) {
        $previous = Get-Content -LiteralPath $destination -Raw -Encoding UTF8 | ConvertFrom-Json
        if ($previous.stripeAccountId -ne $account.id) {
            throw 'The existing demo links belong to a different Stripe account.'
        }
        foreach ($entry in $previous.PSObject.Properties) { $links[$entry.Name] = $entry.Value }
    }

    foreach ($offer in $offers) {
        $record = $links[$offer.id]
        if ($record -and $record.amountPence -eq $offer.amountPence) {
            $existing = Invoke-Stripe @('get', ("/v1/payment_links/" + $record.paymentLinkId))
            Require-TestObject $existing 'payment_link'
            if ($existing.active -and $existing.url -eq $record.url -and $existing.url -cmatch '^https://buy\.stripe\.com/test_[A-Za-z0-9]+$' -and
                $existing.metadata.ajs_demo_offer -eq $offer.id -and $existing.metadata.ajs_demo_amount -eq [string]$offer.amountPence) {
                Write-Output "Verified existing test link for $($offer.id)."
                continue
            }
            throw "The existing test link for $($offer.id) needs review in Stripe."
        }

        $ref = "ajs-travel-demo-$($offer.id)-$($offer.amountPence)"
        $lookup = Invoke-Stripe @('get', '/v1/prices', '-d', "lookup_keys[0]=$ref")
        $price = $lookup.data | Where-Object { $_.lookup_key -eq $ref } | Select-Object -First 1
        if (-not $price) {
            $name = "AJ's Travel demo - $($offer.title) - $($offer.label)"
            $price = Invoke-Stripe @(
                'post', '/v1/prices', '--confirm', '--idempotency', "$ref-price",
                '-d', 'currency=gbp', '-d', "unit_amount=$($offer.amountPence)",
                '-d', "lookup_key=$ref", '-d', "product_data[name]=$name",
                '-d', "metadata[ajs_demo_offer]=$($offer.id)"
            )
        }
        Require-TestObject $price 'price'
        if ($price.unit_amount -ne $offer.amountPence -or $price.currency -ne 'gbp' -or -not $price.active) {
            throw "Unexpected Stripe test price for $($offer.id)."
        }

        $link = Invoke-Stripe @(
            'post', '/v1/payment_links', '--confirm', '--idempotency', "$ref-link",
            '-d', "line_items[0][price]=$($price.id)", '-d', 'line_items[0][quantity]=1',
            '-d', 'payment_method_types[0]=card', '-d', 'after_completion[type]=hosted_confirmation',
            '-d', 'after_completion[hosted_confirmation][custom_message]=Test complete. This demo simulates payment without making a booking.',
            '-d', 'custom_text[submit][message]=Stripe test mode. Use a Stripe test card.',
            '-d', "metadata[ajs_demo_offer]=$($offer.id)", '-d', "metadata[ajs_demo_amount]=$($offer.amountPence)"
        )
        Require-TestObject $link 'payment_link'
        if (-not $link.active -or $link.url -cnotmatch '^https://buy\.stripe\.com/test_[A-Za-z0-9]+$') {
            throw "Stripe did not return a hosted test link for $($offer.id)."
        }

        $links[$offer.id] = @{
            amountPence = $offer.amountPence
            paymentLinkId = $link.id
            url = $link.url
            livemode = $false
        }
        $temp = Join-Path $dataFolder.FullName ('.stripe-links-' + [Guid]::NewGuid().ToString('N'))
        try {
            [System.IO.File]::WriteAllText($temp, ($links | ConvertTo-Json -Depth 5), [System.Text.UTF8Encoding]::new($false))
            Move-Item -LiteralPath $temp -Destination $destination -Force
        } finally {
            if (Test-Path -LiteralPath $temp) { Remove-Item -LiteralPath $temp }
        }
        Write-Output "Saved test link for $($offer.id)."
    }
} finally {
    Pop-Location
}
