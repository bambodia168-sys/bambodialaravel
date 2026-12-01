<?php

namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

final class McpPhase5a2RegistryTest extends TestCase
{
    public function test_registry_overlay_preserves_existing_contracts_and_gates(): void
    {
        $p = new Process(['python3', base_path('support/bambodia-mcp-stage-phase5a2-milestones.py'), '--self-test']);
        $p->mustRun();
        $this->assertStringContainsString('PHASE5A2_SYNTHETIC_REGISTRY=PASS', $p->getOutput());
    }
}
