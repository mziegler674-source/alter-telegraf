{{-- Price aus components/hotel/RoomPresentation.tsx --}}
@props(['room'])
@if ($room['price'])
    <p class="font-serif text-2xl text-[#211f1b]">@if ($room['priceIsFrom'])<span class="mr-1 text-base text-[#756f64]">ab</span>@endif{{ \App\Domain\Support\Money::format($room['price']) }}<span class="ml-1 font-sans text-sm text-[#756f64]">/ Nacht</span></p>
@endif
