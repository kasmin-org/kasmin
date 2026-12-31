{{-- What the script $script says at the fields it checks (App\Support\Input\FieldTexts), and the script itself. Once per page: in layouts.plain and in the administration. --}}
@props(['texts', 'script'])
<template id="kasmin-field-texts" data-texts="{{ json_encode($texts, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) }}"></template>
@vite($script)
