<header class="letterhead" id="school-letterhead">
    <table class="letterhead-layout">
        <tr>
            @if ($branding['logo'])
                <td class="letterhead-logo"><img class="logo" src="{{ $branding['logo'] }}" alt=""></td>
            @endif
            <td class="letterhead-content">
                <p class="school-name">{{ $branding['name'] }}</p>
                <div class="contact">
                    @if ($branding['address']) <div class="contact-address"><strong>School Address:</strong> {{ $branding['address'] }}</div> @endif
                    @if ($branding['phone']) <div class="contact-phone"><strong>Phone:</strong> {{ $branding['phone'] }}</div> @endif
                    @if ($branding['email']) <div class="contact-email"><strong>Email Address:</strong> {{ $branding['email'] }}</div> @endif
                    @if ($branding['website']) <div class="contact-website"><strong>Website:</strong> {{ $branding['website'] }}</div> @endif
                </div>
            </td>
        </tr>
    </table>
</header>
