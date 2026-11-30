<?php

namespace App\Unitman\Infra\Projection;

use App\Unitman\Business\Model\Unit\Event\DeistviePrikreplenoKJobe;
use App\Unitman\Business\Model\Unit\Event\DobavlenProzesVUnit;
use App\Unitman\Business\Model\Unit\Event\KodVetkiIzmenilsyaVHranilishe;
use App\Unitman\Business\Model\Unit\Event\KonfigUnitaUstanovlen;
use App\Unitman\Business\Model\Unit\Event\ObnovlenieUnitaNachalos;
use App\Unitman\Business\Model\Unit\Event\OshibkaDeistviyaUstanovlena;
use App\Unitman\Business\Model\Unit\Event\OshibkaObnovleniyaUnitaUstanovlena;
use App\Unitman\Business\Model\Unit\Event\OshibkaOstanovkiUnitaUstanovlena;
use App\Unitman\Business\Model\Unit\Event\OshibkaPodgotovkiUnitaUstanovlena;
use App\Unitman\Business\Model\Unit\Event\OshibkaSborkiUnitaUstanovlena;
use App\Unitman\Business\Model\Unit\Event\OshibkaSbrosaPodgotovkiUnitaUstanovlena;
use App\Unitman\Business\Model\Unit\Event\OshibkaUdaleniyaUnitaUstanovlena;
use App\Unitman\Business\Model\Unit\Event\OshibkaZapuskaUnitaUstanovlena;
use App\Unitman\Business\Model\Unit\Event\OstanovkaUnitaNachalas;
use App\Unitman\Business\Model\Unit\Event\PeremenieUnitaZapolneni;
use App\Unitman\Business\Model\Unit\Event\PodgotovkaUnitaNachalas;
use App\Unitman\Business\Model\Unit\Event\PometitKakSlomanii;
use App\Unitman\Business\Model\Unit\Event\RedaktirovanieUnitaVklucheno;
use App\Unitman\Business\Model\Unit\Event\RedaktirovanieUnitaVyklucheno;
use App\Unitman\Business\Model\Unit\Event\RedaktorOtkreplenOtUnitu;
use App\Unitman\Business\Model\Unit\Event\RedaktorPrikreplenKUnitu;
use App\Unitman\Business\Model\Unit\Event\SborkaUnitNachalas;
use App\Unitman\Business\Model\Unit\Event\SbrosPodgotovkiNachalsya;
use App\Unitman\Business\Model\Unit\Event\SlomaniyUnitUdalen;
use App\Unitman\Business\Model\Unit\Event\StatistikaPoKonteineruObnovlena;
use App\Unitman\Business\Model\Unit\Event\UdalenieUnitaNachalos;
use App\Unitman\Business\Model\Unit\Event\UnitSbroshenDoSostoyaniyaSborki;
use App\Unitman\Business\Model\Unit\Event\UnitSozdan;
use App\Unitman\Business\Model\Unit\Event\UnitSozdanSystemoi;
use App\Unitman\Business\Model\Unit\Event\UspehDeistviyaUstanovlen;
use App\Unitman\Business\Model\Unit\Event\UspehObnovleniyaUnitaUstanovlen;
use App\Unitman\Business\Model\Unit\Event\UspehOstanovkiUnitaUstanovlen;
use App\Unitman\Business\Model\Unit\Event\UspehPodgotovkiUnitaUstanovlen;
use App\Unitman\Business\Model\Unit\Event\UspehSborkiUnitaUstanovlen;
use App\Unitman\Business\Model\Unit\Event\UspehSbrosaPodgotovkiUnitaUstanovlen;
use App\Unitman\Business\Model\Unit\Event\UspehUdaleniyaUnitaUstanovlen;
use App\Unitman\Business\Model\Unit\Event\UspehZapuskaUnitaUstanovlen;
use App\Unitman\Business\Model\Unit\Event\VipolnenieDeistviyaNachalos;
use App\Unitman\Business\Model\Unit\Event\ZadachaUnitaOtmenena;
use App\Unitman\Business\Model\Unit\Event\ZadachiDobavleniVProzesUnita;
use App\Unitman\Business\Model\Unit\Event\ZapuskUnitNachalsya;
use App\Unitman\Business\Port\Project\ProjectRepository;
use App\Unitman\Business\Port\RunnerPublicAddressProvider;
use App\Unitman\Business\Port\Unit\UnitRunnerRepository;
use App\Unitman\Business\Port\UnitmanSecurityService;
use App\Unitman\Business\ReadModel\Unit\SpisokUnitovReadModel;
use App\Unitman\Business\Utils\IdePort;
use App\Unitman\Business\Utils\SsylkaServisaUtil;
use App\Unitman\Business\Utils\SvyaziPeremenihUtil;
use App\Unitman\Business\Utils\UnitmanClassNameMapEnum;
use App\Unitman\Infra\Repository\Unit\SpisokUnitovRepository;
use App\Utils\EventSauce\AbstractProjection;
use App\Utils\EventSauce\Model\StreamName;

final class SpisokUnitovProjection extends AbstractProjection implements UnitmanProjection
{
    const CODE = 'spisok_unitov';

    public function __construct(
        private SpisokUnitovRepository $repository,
        private ProjectRepository $projectRepository,
        private UnitmanSecurityService $securityService,
        // Необязателен для тестов проекции без БД: без него `runnerId` в
        // read-модели остаётся `null`, что и означает «привязки нет».
        private ?UnitRunnerRepository $unitRunnerRepository = null,
        // Публичный адрес (publicAddress) привязанного раннера (multi-runner).
        // Без него ссылки сервисов/редактора построить нельзя: fallback host
        // запрещён.
        private ?RunnerPublicAddressProvider $runnerPublicAddressProvider = null,
    )
    {
    }

    public function getPriority(): int
    {
        return 1000;
    }


    function isSyncProjection(): bool
    {
        return true;
    }
    function getProjectionName(): string
    {
        return self::CODE;
    }

    function reset(): void
    {
        $this->repository->truncate();
    }

    /**
     * Текущая жёсткая привязка юнита к раннеру. `null` — юнит ещё не
     * привязан (legacy) либо проекция работает без репозитория привязок.
     */
    private function runnerIdDlyaUnita(string $unitId): ?string
    {
        return $this->unitRunnerRepository?->findRunnerIdByUnitId($unitId);
    }

    /**
     * Публичный адрес раннера, к которому привязан юнит.
     *
     * Проекция не должна падать при пересборке для ещё не привязанных
     * (legacy) юнитов: в этом случае ссылки не строятся. Явную доменную
     * ошибку при запросе ссылки даёт `PoluchitSsylkuPoPomoschnikuQuery`.
     */
    private function publicAddressDlyaUnita(string $unitId): ?string
    {
        $runnerId = $this->runnerIdDlyaUnita($unitId);

        if ($runnerId === null || $runnerId === '') {
            return null;
        }

        $publicAddress = $this->runnerPublicAddressProvider?->getPublicAddress($runnerId);

        return $publicAddress === null || trim($publicAddress) === '' ? null : $publicAddress;
    }

    function resetById(string $id): void
    {
        $this->repository->resetById($id);
    }

    function getStreamName(): StreamName
    {
        return new StreamName(UnitmanClassNameMapEnum::Unit->value);
    }

    protected function getExceptionEvents(): array
    {
        return [
            StatistikaPoKonteineruObnovlena::class,
        ];
    }

    /**
     * Read-модель списка юнитов не хранит задачи внутри процесса,
     * поэтому событие осознанно не меняет её данные.
     */
    function handleZadachiDobavleniVProzesUnita(ZadachiDobavleniVProzesUnita $fact): void
    {
    }

    function handleDobavlenProzesVUnit(DobavlenProzesVUnit $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $prozesi = [];
        $prozesi[] = $fact->prozes;
        $readModel = $readModel->copyAndUpdateData([
            'prozesi' => $prozesi,
            // Новый процесс означает новую работу: флаг ошибки от прошлой
            // неудачи больше не является актуальным состоянием юнита.
            // Без сброса он перекрывал бы индикатор «в работе» на карточке.
            'error' => false,
        ]);
        $this->repository->update($readModel);
    }

    function handleUnitSozdan(UnitSozdan $fact): void
    {
        $project = $this->projectRepository->getById($fact->projectId);
        $authorName = $this->securityService->getEmailOrNicknameByUserId($fact->authorId);

        $peremenie = [];

        foreach ($fact->values as $v) {
            $peremenie[] = ['id' => $v['id'], 'value' => $v['value']];
        }

        $readModel = new SpisokUnitovReadModel(
            $fact->id,
            $fact->authorId,
            $authorName,
            $fact->name,
            $fact->projectId,
            $project->getName(),
            $fact->branch,
            commands: $fact->stateAsArray['commands'],
            prozesi:[],
            peremenie: $peremenie,
            volumes: $fact->volumes,
            svyazi: SvyaziPeremenihUtil::sobratSvyaziDlyaReadModel($fact->svyazi, null),
            runnerId: $this->runnerIdDlyaUnita($fact->id),
        );
        $this->repository->insert($readModel);
    }

    function handleUnitSozdanSystemoi(UnitSozdanSystemoi $fact): void
    {
        $project = $this->projectRepository->getById($fact->projectId);
        $authorName = $this->securityService->getEmailOrNicknameByUserId($fact->authorId);
        $readModel = new SpisokUnitovReadModel(
            $fact->id,
            $fact->authorId,
            $authorName,
            $fact->name,
            $fact->projectId,
            $project->getName(),
            $fact->branch,
            $fact->stateAsArray['commands'],
            prozesi:[],
            unitSozdanSystemoi: true,
            runnerId: $this->runnerIdDlyaUnita($fact->id),
        );

        $this->repository->insert($readModel);
    }

    function handleSborkaUnitNachalas(SborkaUnitNachalas $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'unixtimePoslednegoObnovleniyaUnita' => $fact->unixtime,
            'prozes' => $fact->prozess,
            // Пересборка инвалидирует редактор: старый URL может указывать на снесённый контейнер.
            'redaktorLink' => null
        ]);
        $this->repository->update($readModel);
    }

    function handleOshibkaSborkiUnitaUstanovlena(OshibkaSborkiUnitaUstanovlena $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'error' => true,
            'prozes' => $fact->prozess,
            'redaktorLink' => null
        ]);
        $this->repository->update($readModel);
    }

    function handleDeistviePrikreplenoKJobe(DeistviePrikreplenoKJobe $fact): void
    {

    }

    function handleUspehSborkiUnitaUstanovlen(UspehSborkiUnitaUstanovlen $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);

        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'error' => false,
            'prozes' => $fact->prozess,
            'redaktorLink' => null
        ]);
        $this->repository->update($readModel);
    }

    function handleKonfigUnitaUstanovlen(KonfigUnitaUstanovlen $fact): void
    {
        $links = [];

        $readModel =$this->repository->getById($fact->unitId);

        if (!empty($fact->configUnita['services'])) {
            $project = $this->projectRepository->getById($readModel->projectId);

            $runnerPublicAddress = $this->publicAddressDlyaUnita($readModel->id);
            $projectName = $project->getName();

            foreach ($runnerPublicAddress === null ? [] : $fact->configUnita['services'] as $name => $service) {
                if (!isset($service['ports'])) continue;
                foreach ($service['ports'] as $portData) {
                    $protocol = SsylkaServisaUtil::normalizovatTip(
                        isset($portData['type']) ? (string)$portData['type'] : null
                    );

                    // http, ws и wss — через публичный адрес раннера (для ws/wss
                    // схема выбирается по схеме адреса); остальные протоколы —
                    // напрямую на юнит: `{type}://{unit}.{project}:{port}`.
                    $link = SsylkaServisaUtil::sformirovat(
                        $protocol,
                        $portData['port'] ?? 0,
                        $readModel->name,
                        $projectName,
                        $runnerPublicAddress
                    );

                    if (!empty($portData['startUri'])) {
                        $link .= $portData['startUri'];
                    }
                    $links[] = [
                        'service' => $name,
                        'path' => $link,
                        'port' => $portData['port'],
                        'protocol' => $protocol,
                        'startUri' => $portData['startUri'] ?? null
                    ];
                }
            }
        }

        $deistviya = [];
        if (!empty($fact->configUnita['actions'])) {
            $deistviya = $fact->configUnita['actions'];
        }

        $readModel = $readModel->copyAndUpdateData([
            'links' => $links,
            'deistviya' => $deistviya,
            // Реконсиляция: связи переменных без хелпера отбрасываются,
            // остальные обогащаются данными хелпера.
            'svyazi' => SvyaziPeremenihUtil::sobratSvyaziPoKonfigu($readModel->svyazi, $fact->configUnita)
        ]);
        $this->repository->update($readModel);

    }

    function handlePeremenieUnitaZapolneni(PeremenieUnitaZapolneni $fact): void
    {
        $peremenie = [];

        foreach ($fact->values as $k => $v) {
            $peremenie[] = ['id' => $k, 'value' => $v];
        }

        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'peremenie' => $peremenie,
            'volumes' => $fact->volumes,
            'svyazi' => SvyaziPeremenihUtil::sobratSvyaziDlyaReadModel($fact->svyazi, null)
        ]);
        $this->repository->update($readModel);
    }

    function handlePodgotovkaUnitaNachalas(PodgotovkaUnitaNachalas $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'prozes' => $fact->prozess,
            'redaktorLink' => null
        ]);
        $this->repository->update($readModel);
    }

    function handleOshibkaPodgotovkiUnitaUstanovlena(OshibkaPodgotovkiUnitaUstanovlena $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'error' => true,
            'prozes' => $fact->prozess,
            'redaktorLink' => null
        ]);
        $this->repository->update($readModel);
    }

    function handleUspehPodgotovkiUnitaUstanovlen(UspehPodgotovkiUnitaUstanovlen $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);

        $runnerPublicAddress = $this->publicAddressDlyaUnita($readModel->id);

        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'error' => false,
            'prozes' => $fact->prozess,
            'redaktorLink' => $runnerPublicAddress === null ? null : SsylkaServisaUtil::sformirovat(
                'http',
                IdePort::izOkruzheniya(),
                $readModel->name,
                $readModel->projectName,
                $runnerPublicAddress
            )
        ]);
        $this->repository->update($readModel);
    }

    function handleObnovlenieUnitaNachalos(ObnovlenieUnitaNachalos $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'unixtimePoslednegoObnovleniyaUnita' => $fact->unixtime,
            'prozes' => $fact->prozess
        ]);
        $this->repository->update($readModel);
    }

    function handleOshibkaObnovleniyaUnitaUstanovlena(OshibkaObnovleniyaUnitaUstanovlena $fact): void
    {

        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'error' => true,
            'prozes' => $fact->prozess
        ]);
        $this->repository->update($readModel);
    }

    function handleUspehObnovleniyaUnitaUstanovlen(UspehObnovleniyaUnitaUstanovlen $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'error' => false,
            'prozes' => $fact->prozess
        ]);
        $this->repository->update($readModel);
    }

    function handleSbrosPodgotovkiNachalsya(SbrosPodgotovkiNachalsya $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'prozes' => $fact->prozess,
            'redaktorLink' => null
        ]);
        $this->repository->update($readModel);
    }

    function handleOshibkaSbrosaPodgotovkiUnitaUstanovlena(OshibkaSbrosaPodgotovkiUnitaUstanovlena $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'error' => true,
            'prozes' => $fact->prozess
        ]);
        $this->repository->update($readModel);
    }

    function handleUspehSbrosaPodgotovkiUnitaUstanovlen(UspehSbrosaPodgotovkiUnitaUstanovlen $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'error' => false,
            'prozes' => $fact->prozess,
            'redaktorLink' => null
        ]);
        $this->repository->update($readModel);
    }

    function handleZapuskUnitNachalsya(ZapuskUnitNachalsya $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'prozes' => $fact->prozess
        ]);
        $this->repository->update($readModel);
    }

    function handleOshibkaZapuskaUnitaUstanovlena(OshibkaZapuskaUnitaUstanovlena $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'error' => true,
            'prozes' => $fact->prozess
        ]);
        $this->repository->update($readModel);
    }

    function handleUspehZapuskaUnitaUstanovlen(UspehZapuskaUnitaUstanovlen $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'error' => false,
            'prozes' => $fact->prozess,
            'zapushen' => true
        ]);
        $this->repository->update($readModel);
    }

    function handleOstanovkaUnitaNachalas(OstanovkaUnitaNachalas $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'prozes' => $fact->prozess
        ]);
        $this->repository->update($readModel);
    }

    function handleOshibkaOstanovkiUnitaUstanovlena(OshibkaOstanovkiUnitaUstanovlena $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'prozes' => $fact->prozess,
            'error' => true
        ]);
        $this->repository->update($readModel);
    }

    function handleUspehOstanovkiUnitaUstanovlen(UspehOstanovkiUnitaUstanovlen $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'error' => false,
            'prozes' => $fact->prozess,
            'zapushen' => false
        ]);
        $this->repository->update($readModel);
    }

    function handleUdalenieUnitaNachalos(UdalenieUnitaNachalos $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'prozes' => $fact->prozess
        ]);
        $this->repository->update($readModel);
    }

    function handleOshibkaUdaleniyaUnitaUstanovlena(OshibkaUdaleniyaUnitaUstanovlena $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'error' => true,
            'prozes' => $fact->prozess
        ]);
        $this->repository->update($readModel);
    }

    function handlePometitKakSlomanii(PometitKakSlomanii $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $data = [
            'commands' => $fact->stateAsArray['commands'],
            'error' => true,
        ];
        if ($fact->prozess) {
            $data['prozes'] = $fact->prozess;
        }
        $readModel = $readModel->copyAndUpdateData($data);
        $this->repository->update($readModel);
    }

    function handleUspehUdaleniyaUnitaUstanovlen(UspehUdaleniyaUnitaUstanovlen $fact): void
    {
        $this->repository->delete($fact->unitId);
    }
    function handleSlomaniyUnitUdalen(SlomaniyUnitUdalen $fact): void
    {
        $this->repository->delete($fact->unitId);
    }

    function handleKodVetkiIzmenilsyaVHranilishe(KodVetkiIzmenilsyaVHranilishe $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'unixtimePoslednegoObnovleniyaVHranilishe' => $fact->unixtime,
        ]);
        $this->repository->update($readModel);
    }

    function handleVipolnenieDeistviyaNachalos(VipolnenieDeistviyaNachalos $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'prozes' => $fact->prozess
        ]);
        $this->repository->update($readModel);
    }

    function handleUspehDeistviyaUstanovlen(UspehDeistviyaUstanovlen $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'commands' => $fact->stateAsArray['commands'],
            'prozes' => $fact->prozess

        ]);
        $this->repository->update($readModel);
    }

    function handleOshibkaDeistviyaUstanovlena(OshibkaDeistviyaUstanovlena $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'error' => true,
            'commands' => $fact->stateAsArray['commands'],
            'prozes' => $fact->prozess
        ]);
        $this->repository->update($readModel);
    }

    function handleUnitSbroshenDoSostoyaniyaSborki(UnitSbroshenDoSostoyaniyaSborki $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $readModel = $readModel->copyAndUpdateData([
            'error' => false,
            'commands' => $fact->stateAsArray['commands'],
            'zapushen' => false
        ]);
        $this->repository->update($readModel);
    }

    function handleZadachaUnitaOtmenena(ZadachaUnitaOtmenena $fact): void
    {
        $readModel =$this->repository->getById($fact->unitId);
        $data = [
            'error' => true,
            'prozes' => $fact->prozess
        ];

        if ($fact->stateAsArray) {
            $data['commands'] = $fact->stateAsArray['commands'];
        }
        $readModel = $readModel->copyAndUpdateData($data);
        $this->repository->update($readModel);
    }

    function handleRedaktirovanieUnitaVklucheno(RedaktirovanieUnitaVklucheno $fact): void
    {
        $readModel = $this->repository->getById($fact->unitId);
        $this->repository->update($readModel->copyAndUpdateData([
            'redaktirovanieVklucheno' => true,
        ]));
    }

    function handleRedaktirovanieUnitaVyklucheno(RedaktirovanieUnitaVyklucheno $fact): void
    {
        $readModel = $this->repository->getById($fact->unitId);
        $this->repository->update($readModel->copyAndUpdateData([
            'redaktirovanieVklucheno' => false,
        ]));
    }

    function handleRedaktorPrikreplenKUnitu(RedaktorPrikreplenKUnitu $fact): void
    {
        $readModel = $this->repository->getById($fact->unitId);
        $redaktory = $readModel->redaktory;

        if (!in_array($fact->userId, $redaktory, true)) {
            $redaktory[] = $fact->userId;
        }

        $this->repository->update($readModel->copyAndUpdateData([
            'redaktory' => $redaktory,
        ]));
    }

    function handleRedaktorOtkreplenOtUnitu(RedaktorOtkreplenOtUnitu $fact): void
    {
        $readModel = $this->repository->getById($fact->unitId);
        $redaktory = array_values(array_filter(
            $readModel->redaktory,
            static fn (string $id): bool => $id !== $fact->userId,
        ));

        $this->repository->update($readModel->copyAndUpdateData([
            'redaktory' => $redaktory,
        ]));
    }

    function init(): void
    {
        $this->repository->init();
    }

    function destroy(): void
    {
        $this->repository->destroy();
    }
}
