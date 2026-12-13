<?php


use Phinx\Seed\AbstractSeed;

class DancersSeeder extends AbstractSeed
{
    /**
     * Dancers point at events 1 to 3, so those have to exist first
     */
    public function getDependencies(): array
    {
        return ['EventsSeeder'];
    }

    public function run(): void
    {
        $firstNames = ['Anaïs', 'Baptiste', 'Camille', 'Dorian', 'Élise', 'Félix', 'Gabrielle', 'Hugo', 'Inès', 'Jules'];
        $lastNames = ['Dubois', 'Martin', 'Leclercq', 'Simon', 'Lambert', 'Dupont', 'Lemaire', 'Noël', 'Renard', 'Robert'];

        // One hundred arrivals per event, including returning dancers for the attendance charts.
        $data = [];
        foreach ($this->fetchAll('SELECT id, date FROM events WHERE id IN (1, 2, 3)') as $event) {
            $start = new DateTimeImmutable($event['date'] . ' 20:30');
            $minutes = 0;
            foreach ($lastNames as $lastName) {
                foreach ($firstNames as $firstName) {
                    $data[] = [
                        'firstname' => $firstName,
                        'lastname'  => $lastName,
                        'event_id'  => $event['id'],
                        'date'      => $start->modify("+$minutes minutes")->format('Y-m-d H:i:s'),
                        'status'    => 1
                    ];
                    $minutes++;
                }
            }
        }
        $this->table('dancers')
            ->insert($data)
            ->save();
    }
}
