{{-- What is wrong with a row of an import: errors, for which it cannot be brought, and warnings. --}}
@props(['row'])
@foreach ([...$row->errorCodes(), ...$row->warningCodes()] as $code)
    @php([$issue, $field] = array_pad(explode(':', $code, 2), 2, ''))
    <p class="{{ in_array($code, $row->errorCodes(), true) ? 'font-medium text-red-700' : 'text-amber-900' }}"><span aria-hidden="true">{{ in_array($code, $row->errorCodes(), true) ? '✕' : '⚠' }}</span> {{ __('imports.issues.'.$issue, ['field' => $field === '' ? '' : __('customers.fields.'.$field)]) }}</p>
@endforeach
