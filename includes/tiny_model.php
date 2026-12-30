<?php
declare(strict_types=1);

/**
 * B16 v5 - Generic 32-byte associative model.
 *
 * The engine has no knowledge of words, language, chat, or frontends.
 *
 * Input:
 *   32 bytes, values 0x00-0xFE
 *   0x00 means unused/end
 *   0xFF is reserved and rejected
 *
 * Output:
 *   Up to 32 bytes, values 0x01-0xFE
 *   0x00 is the learned stop value
 *
 * Each active input position/value is a feature.
 * Each feature casts votes for output position/value associations.
 */

final class TinyContextToBytesModel
{
    public const VERSION = 5;
    public const INPUT_SIZE = 32;
    public const OUTPUT_SIZE = 32;
    public const MIN_BYTE = 1;
    public const MAX_BYTE = 254;
    public const STOP_BYTE = 0;

    /**
     * Structure:
     * [
     *   feature_id => [
     *     output_position => [
     *       output_byte => vote_count
     *     ]
     *   ]
     * ]
     *
     * feature_id = input_position * 254 + input_byte - 1
     */
    private array $weights = [];

    private int $trainingSamples = 0;

    public function __construct(array $data = [])
    {
        if (($data['version'] ?? null) === self::VERSION
            && isset($data['weights'])
            && is_array($data['weights'])) {
            $this->weights = $data['weights'];
            $this->trainingSamples = max(
                0,
                (int)($data['training_samples'] ?? 0)
            );
        }
    }

    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true);

        if (!is_array($data)) {
            throw new RuntimeException('Invalid model JSON.');
        }

        return new self($data);
    }

    public function export(): array
    {
        return [
            'version' => self::VERSION,
            'input_size' => self::INPUT_SIZE,
            'output_size' => self::OUTPUT_SIZE,
            'training_samples' => $this->trainingSamples,
            'weights' => $this->weights,
        ];
    }

    public function getTrainingSamples(): int
    {
        return $this->trainingSamples;
    }

    public function getFeatureCount(): int
    {
        return count($this->weights);
    }

    public function getWeightCount(): int
    {
        $count = 0;

        foreach ($this->weights as $positions) {
            if (!is_array($positions)) {
                continue;
            }

            foreach ($positions as $values) {
                if (is_array($values)) {
                    $count += count($values);
                }
            }
        }

        return $count;
    }

    /**
     * Convert an incoming sequence into exactly 32 byte values.
     * Missing positions are padded with 0x00.
     */
    public static function normalizeInput(array $input): array
    {
        if (count($input) > self::INPUT_SIZE) {
            throw new InvalidArgumentException(
                'Input cannot contain more than 32 bytes.'
            );
        }

        $result = [];

        foreach ($input as $value) {
            if (!is_numeric($value)) {
                throw new InvalidArgumentException('Input contains a non-numeric byte.');
            }

            $byte = (int)$value;

            if ($byte < 0 || $byte > self::MAX_BYTE) {
                throw new InvalidArgumentException(
                    'Input bytes must be between 0 and 254. 255 is reserved.'
                );
            }

            $result[] = $byte;
        }

        while (count($result) < self::INPUT_SIZE) {
            $result[] = 0;
        }

        return $result;
    }

    /**
     * Convert target output into a sequence of data bytes.
     * The stop marker is learned separately.
     */
    public static function normalizeOutput(array $output): array
    {
        if (count($output) > self::OUTPUT_SIZE) {
            throw new InvalidArgumentException(
                'Output cannot contain more than 32 bytes.'
            );
        }

        $result = [];

        foreach ($output as $value) {
            if (!is_numeric($value)) {
                throw new InvalidArgumentException('Output contains a non-numeric byte.');
            }

            $byte = (int)$value;

            if ($byte < self::MIN_BYTE || $byte > self::MAX_BYTE) {
                throw new InvalidArgumentException(
                    'Output data bytes must be between 1 and 254.'
                );
            }

            $result[] = $byte;
        }

        return $result;
    }

    private static function featureId(int $inputPosition, int $inputByte): int
    {
        return ($inputPosition * 254) + ($inputByte - 1);
    }

    /**
     * Train one input/output association.
     *
     * Every active input byte votes for each output byte at its
     * corresponding output position.
     *
     * The target's end position receives a stop vote.
     */
    public function train(array $input, array $output): array
    {
        $input = self::normalizeInput($input);
        $output = self::normalizeOutput($output);

        $activeFeatures = [];

        foreach ($input as $position => $byte) {
            if ($byte === 0) {
                continue;
            }

            $activeFeatures[] = self::featureId($position, $byte);
        }

        if (!$activeFeatures) {
            throw new InvalidArgumentException(
                'Input must contain at least one non-zero byte.'
            );
        }

        foreach ($activeFeatures as $featureId) {
            foreach ($output as $outputPosition => $outputByte) {
                if (!isset($this->weights[$featureId])) {
                    $this->weights[$featureId] = [];
                }

                if (!isset($this->weights[$featureId][$outputPosition])) {
                    $this->weights[$featureId][$outputPosition] = [];
                }

                $current = (int)(
                    $this->weights[$featureId][$outputPosition][$outputByte] ?? 0
                );

                $this->weights[$featureId][$outputPosition][$outputByte] =
                    min(2147483647, $current + 1);
            }

            // Teach this feature where the output ends.
            $stopPosition = count($output);

            if ($stopPosition < self::OUTPUT_SIZE) {
                if (!isset($this->weights[$featureId][$stopPosition])) {
                    $this->weights[$featureId][$stopPosition] = [];
                }

                $currentStop = (int)(
                    $this->weights[$featureId][$stopPosition][0] ?? 0
                );

                $this->weights[$featureId][$stopPosition][0] =
                    min(2147483647, $currentStop + 1);
            }
        }

        $this->trainingSamples++;

        return [
            'success' => true,
            'training_samples' => $this->trainingSamples,
            'active_features' => count($activeFeatures),
            'output_bytes' => count($output),
        ];
    }

    /**
     * Predict up to 32 output bytes.
     *
     * At each output position, votes from all active input features
     * are added together. The highest-scoring byte wins.
     *
     * A stop vote must be strictly higher than the best data-byte
     * vote to stop generation.
     */
    public function predict(array $input): array
    {
        $input = self::normalizeInput($input);

        $activeFeatures = [];

        foreach ($input as $position => $byte) {
            if ($byte === 0) {
                continue;
            }

            $activeFeatures[] = self::featureId($position, $byte);
        }

        if (!$activeFeatures) {
            return [
                'output' => [],
                'scores' => [],
                'matched_features' => 0,
            ];
        }

        $result = [];
        $positionScores = [];

        for ($outputPosition = 0;
             $outputPosition < self::OUTPUT_SIZE;
             $outputPosition++) {

            $scores = [];

            foreach ($activeFeatures as $featureId) {
                $votes = $this->weights[$featureId][$outputPosition] ?? [];

                if (!is_array($votes)) {
                    continue;
                }

                foreach ($votes as $byte => $count) {
                    $byte = (int)$byte;
                    $count = (int)$count;

                    if ($count <= 0) {
                        continue;
                    }

                    $scores[$byte] = ($scores[$byte] ?? 0) + $count;
                }
            }

            if (!$scores) {
                break;
            }

            $stopScore = (int)($scores[0] ?? 0);
            unset($scores[0]);

            $bestByte = null;
            $bestScore = 0;

            foreach ($scores as $byte => $score) {
                $byte = (int)$byte;
                $score = (int)$score;

                if ($score > $bestScore
                    || ($score === $bestScore
                        && ($bestByte === null || $byte < $bestByte))) {
                    $bestByte = $byte;
                    $bestScore = $score;
                }
            }

            $positionScores[] = [
                'position' => $outputPosition,
                'best_byte_score' => $bestScore,
                'stop_score' => $stopScore,
            ];

            if ($bestByte === null || $bestScore === 0) {
                break;
            }

            if ($stopScore > $bestScore) {
                break;
            }

            $result[] = $bestByte;
        }

        return [
            'output' => $result,
            'scores' => $positionScores,
            'matched_features' => count($activeFeatures),
        ];
    }

    public function reset(): void
    {
        $this->weights = [];
        $this->trainingSamples = 0;
    }
}