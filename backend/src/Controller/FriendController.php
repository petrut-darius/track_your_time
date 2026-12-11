<?php

namespace App\Controller;

use App\Entity\Friendship;
use App\Entity\User;
use App\Message\LiveNotificationMessage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Finder\Exception\AccessDeniedException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class FriendController extends AbstractController
{
    public function __construct(private EntityManagerInterface $em, private MessageBusInterface $bus)
    {
    }

    #[Route("/api/friends", name: "app_api_friend", methods: ["GET"])]
    public function index(#[CurrentUser] User $user): Response
    {
        $friendships = $this->em->getRepository(Friendship::class)->createQueryBuilder('f')
                                                                    ->andWhere("f.status = :status")
                                                                    ->andWhere("f.user = :user OR f.friend = :user")
                                                                    ->setParameter("status", "accepted")
                                                                    ->setParameter("user", $user)
                                                                    ->getQuery()
                                                                    ->getResult();

        $data = array_map(fn(Friendship $friendship) => [
            "id" => $friendship->getId(),
            "status" => $friendship->getStatus(),
            "friend" => $friendship->getOtherUser($user),
        ], $friendships);

        return $this->json(["data" => $data], Response::HTTP_OK, [], ["groups" => "friendship:read"]);
    }

    #[Route("/api/friend-requests", name: "app_api_friend_requests", methods: ["GET"])]
    public function getFriendRequests(#[CurrentUser] User $user): Response
    {
        $friendRequests = $this->em->getRepository(Friendship::class)->createQueryBuilder("f")
                                                                    ->andWhere("f.status = :status")
                                                                    ->andWhere("f.friend = :user")
                                                                    ->setParameter("status", "pending")
                                                                    ->setParameter("user", $user)
                                                                    ->getQuery()
                                                                    ->getResult();

        $data = array_map(fn(Friendship $friendship) => [
            "id" => $friendship->getId(),
            "status" => $friendship->getStatus(),
            "friend" => $friendship->getOtherUser($user),
        ], $friendRequests);

        return $this->json(["data" => $data], Response::HTTP_OK, [], ["groups" => "friendship:read"]);
    }

    #[Route('/api/add-friend/{id}', name: 'app_api_friend_create', methods: ["POST"], requirements: ["id" => "\d+"])]
    public function create(#[CurrentUser] User $user, #[MapEntity(mapping: ["id" => "id"])] User $friend): Response
    {
        if($this->em->getRepository(Friendship::class)->findOneBy(["user" => $user, 'friend' => $friend])) {
            return $this->json([
                "error" => "The friend request is pending."
            ], Response::HTTP_CONFLICT);
        }

        $friendship = new Friendship();
        $friendship->setUser($user)
                    ->setFriend($friend)
                    ->setStatus("pending");

        $this->em->persist($friendship);
        $this->em->flush();

        $this->bus->dispatch(new LiveNotificationMessage(
            "friendship-sent",
            $user->getId(),
            $user->getUsername() . " has sent you a friend request!",
            $friend->getId(),
        ));

        return $this->json([
            "data" => [
                "message" => "Friend request pending.",
            ]
        ], Response::HTTP_CREATED);
    }

    #[Route("/api/update-friend/{id}", name: "app_api_friend_update", methods: ["PATCH"], requirements: ["id" => "\d+"])]
    public function update(#[CurrentUser] User $user, Friendship $friendship): Response
    {
        if(!$friendship) {
            throw $this->createNotFoundException();
        }

        if($friendship->getFriend() !== $user) {
            throw new AccessDeniedException();
        }

        $friendship->setStatus("accepted");

        $this->em->flush();

        $friendships = $this->em->getRepository(Friendship::class)->createQueryBuilder('f')
                                                                    ->andWhere("f.status = :status")
                                                                    ->andWhere("f.user = :user OR f.friend = :user")
                                                                    ->setParameter("status", "accepted")
                                                                    ->setParameter("user", $user)
                                                                    ->getQuery()
                                                                    ->getResult();

        foreach($friendships as $friend) {
            $friendId = $friend->getOtherUser($user)->getId();

            $this->bus->dispatch(new LiveNotificationMessage(
                "friendship-accepted",
                $user->getId(),
                $user->getUsername() . " has accepted you friend request!",
                $friendId,
            ));
        }

        return $this->json([
            "data" => [
                "message" => "Friend request accepted.",
            ]
        ], Response::HTTP_OK);
    }

    #[Route("/api/remove-friend/{friendId}", name: "app_api_friend_delete", methods: ["DELETE"], requirements: ["friendId" => "\d+"])]
    public function delete(#[CurrentUser] User $user, int $friendId): Response
    {
        $friend = $this->em->getRepository(User::class)->findOneBy(["id" => $friendId]);


        if($friend !== $user) { 
            $friendship = $this->em->getRepository(Friendship::class)->createQueryBuilder('f')
                                                                    ->andWhere("(f.status IN (:statuses))")
                                                                    ->andWhere("(f.user = :user AND f.friend = :friend) OR (f.user = :friend AND f.friend = :user)")
                                                                    ->setParameter("statuses", ["accepted", "pending"])
                                                                    ->setParameter("user", $user)
                                                                    ->setParameter("friend", $friend)
                                                                    ->getQuery()
                                                                    ->getOneOrNullResult();

            if ($friendship !== null) {
                $this->em->remove($friendship);
                $this->em->flush();
            }else{
                return $this->json([
                    "data" => [
                        "friendship" => "Relationship does not exist.",
                    ]
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

        }else{
            return $this->json([
                "data" => [
                    "friendship" => "The user can't delete a friendship with himself.(it shouldn't exist.)",
                ]
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $friendships = $this->em->getRepository(Friendship::class)->createQueryBuilder('f')
                                                                    ->andWhere("f.status = :status")
                                                                    ->andWhere("f.user = :user OR f.friend = :user")
                                                                    ->setParameter("status", "accepted")
                                                                    ->setParameter("user", $user)
                                                                    ->getQuery()
                                                                    ->getResult();

        $data = array_map(fn(Friendship $friendship) => [
            "id" => $friendship->getId(),
            "status" => $friendship->getStatus(),
            "friend" => $friendship->getOtherUser($user),
        ], $friendships);

        return $this->json(["data" => $data], Response::HTTP_OK, [], ["groups" => "friendship:read"]);
    }
}
