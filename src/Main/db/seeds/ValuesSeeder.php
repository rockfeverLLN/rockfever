<?php


use Phinx\Seed\AbstractSeed;

class ValuesSeeder extends AbstractSeed
{
    /**
     * The legal page needs the ROI and TERMS texts to exist
     */
    public function run(): void
    {
        $this->table('values')
            ->insert([
                [
                    'name'  =>  'ROI',
                    'label' =>  'Règlement d\'ordre intérieur',
                    'type'  =>  'html',
                    'value' =>  '<p>Exemple de règlement intérieur pour le site de test.</p>'
                ],
                [
                    'name'  =>  'TERMS',
                    'label' =>  'Conditions générales',
                    'type'  =>  'html',
                    'value' =>  '<p>Exemple de conditions générales pour le site de test.</p>'
                ]
            ])
            ->save();
    }
}
