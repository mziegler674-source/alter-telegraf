{{--
    Verwaltung. Wie app/admin/layout.tsx der Quelle ohne gemeinsamen Rahmen:
    Jede Seite bringt ihren Kopf selbst mit, die Hotelverwaltung den Rahmen
    aus layouts/hotel-admin (HotelAdminShell).

    Abweichung D15: Die Quelle setzt fuer /admin keine eigenen Metadaten
    (also "index, follow" aus app/layout.tsx; robots.txt sperrt /admin).
    Hier zusaetzlich "noindex, nofollow".
--}}
@extends('layouts.base')

@section('robots', 'noindex, nofollow')

@section('body')
    @yield('content')
@endsection
