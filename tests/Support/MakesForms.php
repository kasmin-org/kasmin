<?php

namespace Tests\Support;

use App\Models\Form;

/** A second form besides the safety sheet, as an organisation makes one: for everybody, not confidential, asked for always. */
trait MakesForms
{
    private function generalForm(): Form
    {
        $form = Form::query()->create(['key' => 'general_information', 'name' => 'General information', 'confirm_every_days' => 365, 'sort' => 20]);
        $form->fields()->create(['key' => 'travel', 'type' => 'choice', 'label' => 'How do you travel?', 'help' => 'So that we can plan.', 'sensitivity' => 'normal', 'sort' => 10,
            'choices' => [['label' => 'Car'], ['label' => 'Train'], ['label' => 'Bus']]]);

        return $form->load('fields');
    }
}
