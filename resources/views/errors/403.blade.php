{{-- Pages explain their refusals ("Only the owner can remove payments."): that text comes first. --}}
@php $why = trim((string) $exception->getMessage()); $why = in_array($why, ['', 'Forbidden', 'This action is unauthorized.', 'Invalid signature.'], true) ? '' : $why; @endphp
@include('errors._page', ['code' => 403, 'title' => 'You can\'t do this here', 'text' => $why ?: 'This link is no longer valid, or your login does not have the right to open it. Ask the owner of the business.', 'back' => $why !== ''])
