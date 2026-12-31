import unittest
from pathlib import Path
import guard


class UpgradeTests(unittest.TestCase):
    def test_origins(self):
        good = ' 500 http://my.archive.ubuntu.com/ubuntu noble/main amd64 Packages'
        guard.sources(good)
        for bad in ('example.org', 'my.archive.ubuntu.com.example.org', 'file:local'):
            with self.assertRaises(ValueError):
                guard.sources(good + '\n' + good.replace('my.archive.ubuntu.com', bad))

    def test_plan(self):
        path = Path(__file__).with_name('runtime.plan')
        plan = path.read_text() if path.exists() else 'nginx=1.24\nmariadb-server=1:10.11.1'
        if path.exists():
            self.assertEqual(22, len(plan.splitlines()))
        output = '\n'.join('Inst %s (%s Ubuntu:24.04/noble [amd64])' % tuple(row.split('='))
                           for row in plan.splitlines())
        guard.transaction(output, plan)
        for change in (output + '\nRemv sudo', output.replace('Ubuntu:', 'Other:'),
                       output.replace('Inst nginx (', 'Inst nginx [1] ('),
                       output + '\nInst extra (1 Ubuntu:24.04/noble [all])',
                       output.split('\n', 1)[1], output.replace('10.11.', '10.12.')):
            with self.assertRaises(ValueError):
                guard.transaction(change, plan)


if __name__ == '__main__':
    unittest.main()
