<?php

namespace Database\Seeders;

use App\Models\FormTemplate;
use Illuminate\Database\Seeder;

class FormTemplateSeeder extends Seeder
{
    /**
     * Seed the form_templates table with 4 default templates.
     */
    public function run(): void
    {
        FormTemplate::create([
            'name' => 'Contact Form',
            'description' => 'A standard contact form with name, email, phone, subject, and message fields.',
            'category' => 'contact',
            'fields_schema' => [
                [
                    'type' => 'text',
                    'label' => 'Name',
                    'is_required' => true,
                    'help_text' => 'Your full name',
                ],
                [
                    'type' => 'email',
                    'label' => 'Email',
                    'is_required' => true,
                    'help_text' => 'Your email address',
                ],
                [
                    'type' => 'text',
                    'label' => 'Phone',
                    'is_required' => false,
                    'help_text' => 'Your phone number (optional)',
                ],
                [
                    'type' => 'text',
                    'label' => 'Subject',
                    'is_required' => true,
                    'help_text' => 'What is this about?',
                ],
                [
                    'type' => 'textarea',
                    'label' => 'Message',
                    'is_required' => false,
                    'help_text' => 'Your message',
                ],
            ],
            'is_active' => true,
        ]);

        FormTemplate::create([
            'name' => 'Survey',
            'description' => 'A quick satisfaction survey with rating and recommendation questions.',
            'category' => 'survey',
            'fields_schema' => [
                [
                    'type' => 'radio',
                    'label' => 'Satisfaction',
                    'is_required' => true,
                    'options' => [
                        '1' => 'Very Unsatisfied',
                        '2' => 'Unsatisfied',
                        '3' => 'Neutral',
                        '4' => 'Satisfied',
                        '5' => 'Very Satisfied',
                    ],
                    'help_text' => 'How satisfied are you?',
                ],
                [
                    'type' => 'textarea',
                    'label' => 'Comments',
                    'is_required' => false,
                    'help_text' => 'Any additional comments?',
                ],
                [
                    'type' => 'radio',
                    'label' => 'Would Recommend',
                    'is_required' => true,
                    'options' => [
                        'yes' => 'Yes',
                        'no' => 'No',
                    ],
                    'help_text' => 'Would you recommend us to others?',
                ],
            ],
            'is_active' => true,
        ]);

        FormTemplate::create([
            'name' => 'Feedback Form',
            'description' => 'Collect detailed feedback with type categorization and rating.',
            'category' => 'feedback',
            'fields_schema' => [
                [
                    'type' => 'select',
                    'label' => 'Rating',
                    'is_required' => true,
                    'options' => array_combine(
                        range(1, 10),
                        range(1, 10),
                    ),
                    'help_text' => 'Rate your experience from 1 to 10',
                ],
                [
                    'type' => 'radio',
                    'label' => 'Feedback Type',
                    'is_required' => true,
                    'options' => [
                        'bug' => 'Bug Report',
                        'feature' => 'Feature Request',
                        'general' => 'General Feedback',
                    ],
                    'help_text' => 'What type of feedback is this?',
                ],
                [
                    'type' => 'textarea',
                    'label' => 'Details',
                    'is_required' => false,
                    'help_text' => 'Please provide details about your feedback',
                ],
            ],
            'is_active' => true,
        ]);

        FormTemplate::create([
            'name' => 'Registration',
            'description' => 'A simple registration form with name, email, and terms acceptance.',
            'category' => 'registration',
            'fields_schema' => [
                [
                    'type' => 'text',
                    'label' => 'Full Name',
                    'is_required' => true,
                    'help_text' => 'Your full name',
                ],
                [
                    'type' => 'email',
                    'label' => 'Email',
                    'is_required' => true,
                    'help_text' => 'Your email address',
                ],
                [
                    'type' => 'checkbox',
                    'label' => 'Terms',
                    'is_required' => true,
                    'options' => [
                        'accepted' => 'I accept the terms and conditions',
                    ],
                    'help_text' => 'You must accept the terms to register',
                ],
            ],
            'is_active' => true,
        ]);
    }
}
