<?php

namespace App\Services;

use App\Models\PatientClinicalReport;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;

/**
 * Renders a clinical report to a PDF with dompdf and stores it on the local
 * disk, so a ready-made file exists as soon as the admin saves the report and
 * can simply be streamed later instead of being rendered on every request.
 */
class ClinicalReportPdfService
{
    /** Disk the generated PDFs live on (web-accessible via /storage). */
    private const DISK = 'public';

    /** Relative (to the disk root) path of a report's generated PDF. */
    public function relativePath(PatientClinicalReport $report): string
    {
        return 'reports/' . $report->report_code . '.pdf';
    }

    /** Absolute path of the stored PDF, or null when it has not been generated. */
    public function path(PatientClinicalReport $report): ?string
    {
        $relative = $this->relativePath($report);

        return Storage::disk(self::DISK)->exists($relative)
            ? Storage::disk(self::DISK)->path($relative)
            : null;
    }

    /** Public URL of the stored PDF (e.g. http://host/storage/reports/REP-00001.pdf). */
    public function url(PatientClinicalReport $report): string
    {
        return Storage::disk(self::DISK)->url($this->relativePath($report));
    }

    /**
     * Builds the PDF bytes for a report. Selects the appropriate Blade template
     * while sharing the exact same header letterhead and gold footer band.
     */
    public function build(PatientClinicalReport $report): string
    {
        $report->loadMissing('patient.customer');

        $viewName = $this->resolveView($report);
        $html = view($viewName, ['v' => $this->values($report)])->render();

        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('chroot', base_path());

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Resolves which template to use based on report_type or display_title.
     */
    private function resolveView(PatientClinicalReport $report): string
    {
        $haystack = strtolower(($report->report_type ?? '') . ' ' . ($report->display_title ?? ''));

        if (str_contains($haystack, 'growth') || str_contains($haystack, 'presentation')) {
            return 'reports.growth-presentation';
        }

        if (str_contains($haystack, 'anomaly')) {
            return 'reports.anomaly-scan';
        }

        if (str_contains($haystack, 'pelvic') || str_contains($haystack, 'gynaecological')) {
            return 'reports.pelvic-wellbeing';
        }

        if (str_contains($haystack, 'abdominal')) {
            return 'reports.abdominal-ultrasound';
        }

        if (str_contains($haystack, 'testicular')) {
            return 'reports.testicular-ultrasound';
        }

        if (str_contains($haystack, '3d') || str_contains($haystack, '4d')) {
            return 'reports.3d-4d-scan';
        }

        if (str_contains($haystack, 'gender')) {
            return 'reports.gender-wellbeing';
        }

        if (str_contains($haystack, 'early pregnancy') || str_contains($haystack, 'reassurance')) {
            return 'reports.early-pregnancy';
        }

        return view()->exists('reports.growth-presentation') ? 'reports.growth-presentation' : (view()->exists('reports.anomaly-scan') ? 'reports.anomaly-scan' : (view()->exists('reports.3d-4d-scan') ? 'reports.3d-4d-scan' : 'reports.early-pregnancy'));
    }

    /** Generates the PDF and writes it to storage, returning the relative path. */
    public function generate(PatientClinicalReport $report): string
    {
        $relative = $this->relativePath($report);

        Storage::disk(self::DISK)->put($relative, $this->build($report));

        return $relative;
    }

    /**
     * Flattens the stored report/patient fields into the display values the
     * template needs, mirroring the patient-facing report page.
     */
    private function values(PatientClinicalReport $report): array
    {
        $data = is_array($report->report_data) ? $report->report_data : [];
        $patient = $report->patient;

        $name = $patient
            ? trim(collect([$patient->title, $patient->first_name, $patient->last_name])->filter()->implode(' '))
            : '';

        $fetalNumber = $this->text($data['fetalNumber'] ?? '');
        $multipleVal = $this->text($data['multiple'] ?? '');
        $isMultiple = strtolower($fetalNumber) === 'multiple' || strtolower($multipleVal) === 'yes';

        $gestation = $this->text($data['gestation'] ?? '');
        if (!$gestation && (!empty($data['gestationWeeks']) || !empty($data['gestationDays']))) {
            $w = $this->text($data['gestationWeeks'] ?? '');
            $d = $this->text($data['gestationDays'] ?? '');
            $parts = [];
            if ($w) $parts[] = $w . ' Weeks';
            if ($d) $parts[] = $d . ' Days';
            $gestation = implode(' ', $parts);
        }

        $haystack = strtolower(($report->report_type ?? '') . ' ' . ($report->display_title ?? ''));

        $isPelvic = str_contains($haystack, 'pelvic') || str_contains($haystack, 'gynaecological');
        $isAbdominal = str_contains($haystack, 'abdominal');
        $isTesticular = str_contains($haystack, 'testicular');
        $isReassuranceOrEarly = str_contains($haystack, 'reassurance') || str_contains($haystack, 'early pregnancy');

        $defaultComments = 'Advised to follow NHS antenatal care pathway.';
        if (str_contains($haystack, 'growth') || str_contains($haystack, 'presentation') || str_contains($haystack, 'gender')) {
            $defaultComments = 'Normal growth velocity. Advised to follow NHS antenatal care pathway.';
        } elseif (str_contains($haystack, 'anomaly')) {
            $defaultComments = 'No obvious fetal abnormalities detected on scan today. Advised to follow NHS antenatal care pathway';
        }

        $patientAddress = trim((string) ($patient?->address ?? ''));
        if (str_contains($patientAddress, '~')) {
            $patientAddress = collect(explode('~', $patientAddress))
                ->map(fn($v) => trim($v))
                ->filter()
                ->implode(', ');
        }
        if ($patientAddress === '' && $patient?->customer) {
            $c = $patient->customer;
            $patientAddress = collect([
                $c->address_line_1,
                $c->address_line_2,
                $c->suburb,
                $c->city,
                $c->state,
                $c->zip_code,
                $c->country,
            ])->map(fn($v) => trim((string) $v))->filter()->implode(', ');
        }

        $reportAddress = $this->text($data['address'] ?? '');
        if (str_contains($reportAddress, '~')) {
            $reportAddress = collect(explode('~', $reportAddress))
                ->map(fn($v) => trim($v))
                ->filter()
                ->implode(', ');
        }

        return [
            'title'             => trim(preg_replace('/\s*\(PDF\)\s*$/i', '', (string) $report->display_title)),
            'patient_name'      => $name,
            'dob'               => $this->date($patient?->dob),
            'patient_id'        => $patient?->patient_code ?: 'IHSUS',
            'study_date'        => $this->date($data['studyDate'] ?? $report->created_at),
            'contact_no'        => $this->text($data['contactNo'] ?? ($patient?->phone ?? '')),
            'consent'           => $this->text($data['consentToScan'] ?? '') ?: 'Yes',
            'clinical_indication' => $this->text($data['clinicalIndication'] ?? ($isPelvic ? 'Nil gynae history. Nil medical history.' : '')),
            'scan_method'       => $this->text($data['scanMethod'] ?? '') ?: 'Transabdominal',
            'fetal_heart'       => $this->text($data['fetalHeart'] ?? '') ?: 'Present',
            'fetal_movement'    => $this->text($data['fetalMovement'] ?? ($data['fetalMovements'] ?? ($data['movements'] ?? 'Normal'))),
            'placenta'          => array_key_exists('placenta', $data) ? $this->text($data['placenta']) : ($isReassuranceOrEarly ? '' : 'Anterior'),
            'placenta_site'     => $this->text($data['placentaSite'] ?? ($data['placentaLocation'] ?? ($data['placenta'] ?? 'Fundal'))),
            'singleton'         => $isMultiple ? 'No' : ($this->text($data['singleton'] ?? '') ?: 'Yes'),
            'multiple'          => $isMultiple ? ($multipleVal ?: 'Yes') : ($this->text($data['multiple'] ?? '') ?: 'No'),
            'placental_position' => array_key_exists('placentalPosition', $data) ? $this->text($data['placentalPosition']) : ($isReassuranceOrEarly ? '' : 'Clear of Os'),
            'gestation'         => $gestation,
            'gestation_weeks'   => $this->text($data['gestationWeeks'] ?? ''),
            'gestation_days'    => $this->text($data['gestationDays'] ?? ''),
            'edd'               => $this->date($data['edd'] ?? ''),
            'hc'                => $this->text($data['hc'] ?? ''),
            'hc_weeks'          => $this->text($data['hcWeeks'] ?? ''),
            'hc_days'           => $this->text($data['hcDays'] ?? ''),
            'ac'                => $this->text($data['ac'] ?? ''),
            'ac_weeks'          => $this->text($data['acWeeks'] ?? ''),
            'ac_days'           => $this->text($data['acDays'] ?? ''),
            'fl'                => $this->text($data['fl'] ?? ''),
            'fl_weeks'          => $this->text($data['flWeeks'] ?? ''),
            'fl_days'           => $this->text($data['flDays'] ?? ''),
            'cer'               => $this->text($data['cer'] ?? ($data['cerebellum'] ?? '')),
            'fetal_presentation'=> $this->text($data['fetalPresentation'] ?? ($data['presentation'] ?? 'Cephalic')),
            'fetal_movements'   => $this->text($data['fetalMovements'] ?? ($data['fetalMovement'] ?? ($data['movements'] ?? 'Visualised'))),
            'amniotic_fluid_mpd'=> $this->text($data['amnioticFluidMpd'] ?? ($data['liquorVolume'] ?? '')),
            'end_diastolic_flow'=> $this->text($data['endDiastolicFlow'] ?? ($data['edf'] ?? 'Positive / Normal')),
            'edf'               => $this->text($data['edf'] ?? ($data['endDiastolicFlow'] ?? 'Present')),
            'pi'                => $this->text($data['pi'] ?? ''),
            'ri'                => $this->text($data['ri'] ?? ''),
            'efw_oz_lb'         => $this->text($data['efwOzLb'] ?? ''),
            'efw_grams'         => $this->text($data['efwGrams'] ?? ($data['efw'] ?? '')),
            // Anomaly specific primary & gender fields
            'fetal_heart_beat'  => $this->text($data['fetalHeartBeat'] ?? ($data['fetalHeart'] ?? 'Visualized')),
            'placenta_position' => $this->text($data['placentaPosition'] ?? ($data['placentalPosition'] ?? 'Posterior')),
            'amniotic_fluid'    => $this->text($data['amnioticFluid'] ?? 'Normal'),
            'gender_requested'  => $this->text($data['genderRequested'] ?? 'Yes'),
            'fetal_gender'      => $this->text($data['fetalGender'] ?? 'Female'),
            // Detailed anatomy
            'skull'             => $this->text($data['skull'] ?? 'Normal'),
            'atrium'            => $this->text($data['atrium'] ?? ''),
            'brain_cns'         => $this->text($data['brainCNS'] ?? ($data['brain'] ?? 'Normal')),
            'nuchal'            => $this->text($data['nuchal'] ?? 'Normal'),
            'stomach'           => $this->text($data['stomach'] ?? 'Normal'),
            'abdominal_wall'    => $this->text($data['abdominalWall'] ?? 'Normal'),
            'bowel'             => $this->text($data['bowel'] ?? 'Normal'),
            'kidneys_anatomy'   => $this->text($data['kidneysAnatomy'] ?? ($data['kidneys'] ?? 'Normal')),
            'bladder'           => $this->text($data['bladder'] ?? 'Normal'),
            'spine_sagittal'    => $this->text($data['spineSagittal'] ?? ($data['spine'] ?? 'Normal')),
            'spine_transverse'  => $this->text($data['spineTransverse'] ?? ($data['spine'] ?? 'Normal')),
            'spine_coronal'     => $this->text($data['spineCoronal'] ?? ($data['spine'] ?? 'Normal')),
            'face_lips'         => $this->text($data['faceLips'] ?? 'Normal'),
            'heart_4ch'         => $this->text($data['heart4ch'] ?? ($data['heart'] ?? 'Normal')),
            'situs'             => $this->text($data['situs'] ?? 'Normal'),
            'lvot'              => $this->text($data['lvot'] ?? 'Normal'),
            'rvot'              => $this->text($data['rvot'] ?? 'Normal'),
            'three_vt_view'     => $this->text($data['threeVtView'] ?? 'Normal'),
            'femur_anatomy'     => $this->text($data['femurAnatomy'] ?? ($data['femur'] ?? 'Normal')),
            'both_hands'        => $this->text($data['bothHands'] ?? 'Normal'),
            'both_feet'         => $this->text($data['bothFeet'] ?? 'Normal'),
            'scan_complete'     => $this->text($data['scanComplete'] ?? 'Yes'),
            'comments'          => $this->text($data['comments'] ?? ($data['reportSummary'] ?? $defaultComments)),
            'sonographer'       => $this->text($data['sonographer'] ?? ''),
            'chaperone'         => $this->text($data['chaperone'] ?? ''),
            // Pelvic / Abdominal / Testicular Ultrasound scan specific fields
            'address'           => $reportAddress ?: $patientAddress,
            'nhs_no'            => $this->text($data['nhsNumber'] ?? ($data['nhsNo'] ?? '')),
            'study_description' => $this->text($data['studyDescription'] ?? ($isAbdominal ? 'Abdominal examination' : ($isTesticular ? '' : 'Gynaecological ultrasound'))),
            'referrer'          => $this->text($data['referrer'] ?? 'Self-referral'),
            'decontamination'   => $this->text($data['decontamination'] ?? 'Transabdominal and transvaginal ultrasound examination performed with consent. Consent form signed. Transvaginal probe decontaminated with TRISTEL DUO LOT (10) 816901 Expiry date: 09.07.2026'),
            'lmp'               => $this->text($data['lmp'] ?? ''),
            'para'              => $this->text($data['para'] ?? ''),
            'normal_births'     => $this->text($data['normalBirths'] ?? ''),
            'cs'                => $this->text($data['cs'] ?? ''),
            'scan_findings'     => $this->text($data['scanFindings'] ?? ($isAbdominal
                ? "Liver is normal in size, echotexture and outline. No intra or extra ductal dilatation or focal lesions. Portal vein shows patent venous flow. Thin-walled gall bladder appears normal and shows no pathology within. Common bile duct is within normal limits (mm). \n\nKidneys are normal in size, echotexture and cortical thickness. No obvious evidence of scarring or focal lesions. No hydronephrosis seen bilaterally. Bipolar renal measurements: Right kidney – cm, Left kidney –cm. Spleen is normal in contour and size. Cranio-caudal splenic measurement – cm. Pancreas appear normal where visualised. Partially obscured by gassy shadows. Aorta is of normal calibre, measuring cm in transverse diameter. No obvious ascites seen."
                : ($isTesticular ? '' : "Normal looking anteverted uterus measures : \nThe myometrium is unremarkable\nCx appears normal – up to date with smears. \nEndometrium is well defined/triphasic measuring    mm \nBoth ovaries are normal in size/shape and appearance. \nNil adnexal mass/cyst or free fluid."))),
            'summary'           => $this->text($data['summary'] ?? ($isAbdominal ? 'Normal upper abdominal examination. No obvious cause identified on scan today.' : '')),
            'impression'        => $this->text($data['impression'] ?? ($data['clinicalObservations'] ?? '')),
            'disclaimer'        => $this->text($data['disclaimer'] ?? ($isAbdominal
                ? "Patient is advised to take this report provided by Insight Health Services if seeing GP with the above symptoms. \nThe general upper abdominal ultrasound scan has been performed with care and is intended to aid in monitoring your overall health. However, due to the inherent limitations of ultrasound, not all pathologies may be detected. The findings on today’s scan should be reviewed alongside usual NHS care. This report does not replace a full clinical evaluation. Insight Health service is not liable for any undetected conditions or outcomes."
                : ($isTesticular
                    ? "Patient is advised to take this report provided by Insight Health Services if seeing GP with the above symptoms. \nThe ultrasound scan has been performed with care and is intended to aid in monitoring your overall health. However, due to the inherent limitations of ultrasound, not all pathologies may be detected. The findings on today’s scan should be reviewed alongside usual NHS care. This report does not replace a full clinical evaluation. Insight Health service is not liable for any undetected conditions or outcomes."
                    : "The pelvic ultrasound scan has been performed with care and is intended to aid in monitoring your overall health. However, due to the inherent limitations of ultrasound, not all pathologies may be detected. The findings on today’s scan should be reviewed alongside usual NHS care. This report does not replace a full clinical evaluation. Insight Health service is not liable for any undetected conditions or outcomes."))),
            'status'            => (string) ($report->status ?? 'Finalized'),
            'logoSrc'           => $this->imageDataUri('reports/letterhead.jpg'),
            'footerBg'          => $this->imageDataUri('reports/footer-band-clean.jpg'),
        ];
    }

    private function text(mixed $value): string
    {
        if ($value === null || $value === false) {
            return '';
        }
        if ($value === true) {
            return 'Yes';
        }
        if (is_array($value) || is_object($value)) {
            return json_encode($value);
        }

        return trim((string) $value);
    }

    /** Normalises a Carbon date or "YYYY-MM-DD" string to DD/MM/YYYY. */
    private function date(mixed $value): string
    {
        if (empty($value)) {
            return '';
        }

        try {
            return \Illuminate\Support\Carbon::parse($value)->format('d/m/Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    /** Embeds a public image as a data URI so dompdf needs no filesystem access. */
    private function imageDataUri(string $publicPath): string
    {
        $absolute = public_path($publicPath);
        if (!is_file($absolute)) {
            return '';
        }

        $mime = str_ends_with(strtolower($absolute), '.png') ? 'image/png' : 'image/jpeg';

        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($absolute));
    }
}
