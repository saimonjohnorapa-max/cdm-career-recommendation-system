<?php

namespace App\Http\Controllers;

use App\Models\ExamQuestion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExamBankImportController extends Controller
{
    // Only the pre-approved, randomly salted file can satisfy this digest.
    private const FILE_HASH = '54536f7abe5b281aeb33b1c1dcf0c254447470a74388cfc62d3f2fac985da4d8';
    private const BANK_HASH = '0d49575b17802e09c496e2e6c130b2627a1768e60ec4118d609b30d1cc170ae0';

    public function status()
    {
        $rows = ExamQuestion::bankEntries()->where('is_active', true)
            ->orderBy('question_number')->limit(101)->get();
        $bank = [];
        foreach ($rows as $row) {
            $bank[$row->category][] = [
                $row->question_text, $row->option_a, $row->option_b,
                $row->option_c, $row->option_d, $row->correct_answer,
            ];
        }
        return response()->json([
            'matches_approved_bank' => hash('sha256', json_encode($bank)) === self::BANK_HASH,
        ])->header('Cache-Control', 'no-store');
    }

    public function import(Request $request)
    {
        abort_unless(hash_equals(self::FILE_HASH, hash('sha256', $request->getContent())), 403);
        $bank = $request->json('bank');
        DB::transaction(function () use ($bank) {
            $inserted = DB::table('exam_bank_imports')->insertOrIgnore([
                'edition' => self::FILE_HASH, 'imported_at' => now(),
            ]);
            abort_unless($inserted === 1, 409);
            $rows = [];
            $seen = [];
            foreach ($bank as $category => $items) {
                if (count($items) !== 20) throw new RuntimeException("Invalid count for $category");
                foreach ($items as [$text, $a, $b, $c, $d, $answer]) {
                    $key = ExamQuestion::contentKey($text);
                    if (isset($seen[$key]) || !in_array($answer, ['A','B','C','D'], true)) {
                        throw new RuntimeException('Invalid or duplicate exam question');
                    }
                    $seen[$key] = true;
                    $rows[] = [
                        'question_number' => count($rows) + 1, 'category' => $category,
                        'question_text' => $text, 'option_a' => $a, 'option_b' => $b,
                        'option_c' => $c, 'option_d' => $d, 'correct_answer' => $answer,
                        'difficulty_level' => 'medium', 'is_active' => true,
                        'created_at' => now(), 'updated_at' => now(),
                    ];
                }
            }
            if (count($rows) !== 100) throw new RuntimeException('Expected 100 questions');

            // Retain old IDs, numbers, choices and keys for saved and submitted exams.
            DB::table('exam_questions')->whereNull('archived_at')->update([
                'archived_at' => now(), 'is_active' => false, 'updated_at' => now(),
            ]);
            DB::table('exam_questions')->insert($rows);
            if (!$this->status()->getData()->matches_approved_bank) {
                throw new \RuntimeException('Exam bank verification failed');
            }
        });
        return $this->status();
    }
}
