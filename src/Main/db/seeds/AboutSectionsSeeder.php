<?php


use Phinx\Seed\AbstractSeed;

class AboutSectionsSeeder extends AbstractSeed
{
    /**
     * Run Method.
     *
     * Write your database seeder using this method.
     *
     * More information on writing seeders is available here:
     * http://docs.phinx.org/en/latest/seeding.html
     */
    public function run(): void
    {
        $data = [
            [
                "title"     =>  "Le Staff Rock Fever",
                "content"   =>  "L’équipe vous accueille à chaque soirée et vous aide à faire vos premiers pas sur la piste.",
                "position"  =>  "1"
            ],
            [
                "title"     =>  "L'association UTUC",
                "content"   =>  "L’association organise les soirées Rock Fever à Louvain-la-Neuve.",
                "position"  =>  "2"
            ]
        ];

        $this->table('aboutSections')
            ->insert($data)
            ->save();
    }
}
