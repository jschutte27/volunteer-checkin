<x-mail::message>
# Your sign-in code

Enter this code to check in on your phone:

<x-mail::panel>
<span style="font-size: 28px; letter-spacing: 6px; font-weight: bold;">{{ $code }}</span>
</x-mail::panel>

The code works once and expires in {{ $minutes }} minutes.

If you didn't ask for it, you can ignore this email.

{{ $title }}
</x-mail::message>
