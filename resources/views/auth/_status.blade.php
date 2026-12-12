{{-- Flash status and the first form error for the authentication screens. --}}
@if (session('status'))
    <x-alert tone="success">{{ session('status') }}</x-alert>
@endif
@if ($errors->any())
    <x-alert tone="danger">{{ $errors->first() }}</x-alert>
@endif
