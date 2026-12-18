document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form[data-assignment-check]').forEach(function (form) {
        const warning = form.querySelector('.assignment-warning');
        const conflict = form.querySelector('.assignment-conflict');
        let sequence = 0;

        function assignments() {
            if (form.dataset.assignmentMode === 'single') {
                const course = form.querySelector('[name="cours"]').selectedOptions[0];
                const teacher = form.querySelector('[name="professeur"]');
                return course && course.value ? [{
                    courseId: course.value,
                    courseName: course.textContent.trim(),
                    oldId: course.dataset.professeurId,
                    oldName: course.dataset.professeur,
                    teacherId: teacher.value,
                }] : [];
            }
            return Array.from(form.querySelectorAll('[data-course-id]')).map(function (select) {
                return {
                    courseId: select.dataset.courseId,
                    courseName: select.dataset.courseName,
                    oldId: select.dataset.professeurId,
                    oldName: select.dataset.professeurName,
                    teacherId: select.value,
                };
            });
        }

        async function verify() {
            const current = ++sequence;
            const values = assignments();
            const changes = values.filter(item => item.oldId && item.teacherId !== item.oldId);
            warning.textContent = changes.map(item =>
                'Le cours ' + item.courseName + ' est déjà attribué à ' + item.oldName + '. La réattribution reste possible.'
            ).join(' ');
            warning.classList.toggle('d-none', changes.length === 0);

            const selected = values.filter(item => item.teacherId);
            if (selected.length === 0) {
                conflict.classList.add('d-none');
                return;
            }

            conflict.textContent = 'Vérification des disponibilités…';
            conflict.classList.remove('d-none');
            const body = new FormData();
            selected.forEach(item => body.append('assignments[' + item.courseId + ']', item.teacherId));
            try {
                const response = await fetch(form.dataset.assignmentCheck, {
                    method: 'POST',
                    body: body,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                const result = await response.json();
                if (current !== sequence) return;
                const hasMessage = !response.ok || Boolean(result.message);
                conflict.textContent = result.message || (response.ok ? '' : 'Impossible de vérifier les disponibilités.');
                conflict.classList.toggle('d-none', !hasMessage);
            } catch (error) {
                if (current !== sequence) return;
                conflict.textContent = 'Impossible de vérifier les disponibilités. Réessayez.';
                conflict.classList.remove('d-none');
            }
        }

        form.addEventListener('change', verify);
    });
});
